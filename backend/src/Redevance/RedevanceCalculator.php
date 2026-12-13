<?php

declare(strict_types=1);

namespace App\Redevance;

use App\Entity\BaremeVersion;
use App\Entity\CoefficientBareme;
use App\Entity\TrancheBareme;

/**
 * Calcul pur (sans base de données) de la redevance d'un lieu pour une période, selon une version de barème.
 *
 *  1. Base selon le mode :
 *     - forfait   : montant forfaitaire ;
 *     - criteres  : somme des montants des tranches qui correspondent au lieu, puis multipliée par les
 *                   coefficients des tranches correspondantes (ex. zone × 1,2) ;
 *     - diffusion : nombre de diffusions comptées × prix par diffusion ;
 *     - mixte     : forfait minimum + diffusions au-delà du seuil × prix par diffusion.
 *  2. Majorations et réductions additives : total = base × (1 + Σ majorations − Σ réductions), jamais négatif.
 *  3. Chaque ligne est arrondie au centime ; le total est arrondi au franc (ligne « Arrondi au franc »).
 */
final class RedevanceCalculator
{
    /** @param array<string, mixed> $lieu caractéristiques du lieu (Lieu::caracteristiques()) */
    public function calculer(BaremeVersion $version, array $lieu, int $nbDiffusions, Periode $periode): ResultatCalcul
    {
        $devise = $version->getDevise();
        $lignes = [];
        $avertissements = [];

        // 1. Base
        $base = 0;
        switch ($version->getModeCalcul()) {
            case BaremeVersion::FORFAIT:
                $base = $version->montantForfait() ?? 0;
                $lignes[] = ['libelle' => 'Forfait '.self::periodiciteAdjectif($version->getPeriodicite()), 'detail' => '', 'montant' => $base];
                break;

            case BaremeVersion::CRITERES:
                $base = $this->baseCriteres($version, $lieu, $lignes, $avertissements, $devise);
                break;

            case BaremeVersion::DIFFUSION:
                $prix = $version->montantParDiffusion() ?? 0;
                $base = $nbDiffusions * $prix;
                $lignes[] = ['libelle' => 'Diffusions comptées', 'detail' => \sprintf('%s × %s', self::nombre($nbDiffusions), Argent::format($prix, $devise)), 'montant' => $base];
                break;

            case BaremeVersion::MIXTE:
                $minimum = $version->forfaitMinimum() ?? 0;
                $seuil = $version->getSeuilDiffusions() ?? 0;
                $prix = $version->montantParDiffusion() ?? 0;
                $lignes[] = ['libelle' => 'Forfait minimum', 'detail' => $seuil > 0 ? 'jusqu\'à '.self::nombre($seuil).' diffusions' : '', 'montant' => $minimum];
                $auDela = max(0, $nbDiffusions - $seuil);
                $supplement = $auDela * $prix;
                $lignes[] = ['libelle' => 'Diffusions au-delà du seuil', 'detail' => \sprintf('%s diffusions comptées, %s au-delà × %s', self::nombre($nbDiffusions), self::nombre($auDela), Argent::format($prix, $devise)), 'montant' => $supplement];
                $base = $minimum + $supplement;
                break;

            default:
                throw new \InvalidArgumentException('Mode de calcul inconnu : '.$version->getModeCalcul());
        }

        // 2. Majorations et réductions (additives, sur la base)
        $sommeTaux = 0.0;
        $ajustements = 0;
        foreach ($version->getCoefficients() as $c) {
            if (!$c->sApplique($lieu)) {
                continue;
            }
            $taux = $c->tauxSigne();
            $sommeTaux += $taux;
            $montant = Argent::multiplier($base, $taux / 100);
            $ajustements += $montant;
            $lignes[] = [
                'libelle' => ($c->getSens() === CoefficientBareme::MAJORATION ? 'Majoration' : 'Réduction').' : '.$c->getLibelle(),
                'detail' => \sprintf('%s%s %% de %s', $taux >= 0 ? '+' : '−', self::nombre(abs($taux)), Argent::format($base, $devise)),
                'montant' => $montant,
            ];
        }

        $avantArrondi = $base + $ajustements;
        if ($avantArrondi < 0) {
            $lignes[] = ['libelle' => 'Plancher', 'detail' => 'la redevance ne peut pas être négative', 'montant' => -$avantArrondi];
            $avantArrondi = 0;
        }

        // 3. Arrondi au franc
        $total = Argent::arrondiUnite($avantArrondi);
        if ($total !== $avantArrondi) {
            $lignes[] = ['libelle' => 'Arrondi au franc', 'detail' => '', 'montant' => $total - $avantArrondi];
        }

        return new ResultatCalcul($version, $periode, $nbDiffusions, $lignes, $base, $sommeTaux, $total, $lieu, $avertissements);
    }

    /**
     * @param array<string, mixed>                                  $lieu
     * @param list<array{libelle:string,detail:string,montant:int}> $lignes
     * @param list<string>                                          $avertissements
     */
    private function baseCriteres(BaremeVersion $version, array $lieu, array &$lignes, array &$avertissements, string $devise): int
    {
        $parCritere = [];
        foreach ($version->getTranches() as $t) {
            $parCritere[$t->getCritere()][] = $t;
        }

        $base = 0;
        $coefficients = [];
        foreach ($parCritere as $critere => $tranches) {
            $valeur = self::valeurLieu($critere, $lieu);
            $trouvee = false;
            foreach ($tranches as $t) {
                if (!self::correspond($t, $critere, $lieu)) {
                    continue;
                }
                $trouvee = true;
                if ($t->montant() !== null) {
                    $base += $t->montant();
                    $lignes[] = ['libelle' => self::libelleCritere($critere), 'detail' => $t->libelle(), 'montant' => $t->montant()];
                }
                if ($t->getCoefficient() !== null) {
                    $coefficients[] = $t;
                }
            }
            if (!$trouvee && \in_array($critere, TrancheBareme::NUMERIQUES, true)) {
                $avertissements[] = $valeur === null
                    ? \sprintf('%s du lieu non renseigné(e) : aucune tranche appliquée.', self::libelleCritere($critere))
                    : \sprintf('Aucune tranche ne couvre %s = %s.', mb_strtolower(self::libelleCritere($critere)), $valeur);
            }
        }

        foreach ($coefficients as $t) {
            $nouvelle = Argent::multiplier($base, (float) $t->getCoefficient());
            $lignes[] = [
                'libelle' => 'Coefficient '.self::libelleCritere($t->getCritere()),
                'detail' => \sprintf('%s : × %s', $t->libelle(), self::nombre((float) $t->getCoefficient())),
                'montant' => $nouvelle - $base,
            ];
            $base = $nouvelle;
        }

        if ($parCritere === []) {
            $avertissements[] = 'Ce barème n\'a aucune tranche.';
        }

        return $base;
    }

    /** @param array<string, mixed> $lieu */
    private static function correspond(TrancheBareme $t, string $critere, array $lieu): bool
    {
        if ($critere === TrancheBareme::ZONE) {
            // Une zone désigne un quartier ou une ville.
            return $t->correspond($lieu['quartier'] ?? null) || $t->correspond($lieu['ville'] ?? null);
        }

        return $t->correspond(self::valeurLieu($critere, $lieu));
    }

    /** @param array<string, mixed> $lieu */
    private static function valeurLieu(string $critere, array $lieu): int|float|string|null
    {
        return match ($critere) {
            TrancheBareme::SURFACE => $lieu['surfaceM2'] ?? null,
            TrancheBareme::PLACES => $lieu['nbPlaces'] ?? null,
            TrancheBareme::CATEGORIE => $lieu['categorie'] ?? null,
            TrancheBareme::ZONE => $lieu['quartier'] ?? $lieu['ville'] ?? null,
            default => null,
        };
    }

    private static function libelleCritere(string $critere): string
    {
        return match ($critere) {
            TrancheBareme::SURFACE => 'Surface',
            TrancheBareme::PLACES => 'Nombre de places',
            TrancheBareme::ZONE => 'Zone',
            TrancheBareme::CATEGORIE => 'Catégorie',
            default => $critere,
        };
    }

    private static function periodiciteAdjectif(string $p): string
    {
        return match ($p) {
            Periode::TRIMESTRIELLE => 'trimestriel',
            Periode::ANNUELLE => 'annuel',
            default => 'mensuel',
        };
    }

    private static function nombre(int|float $v): string
    {
        return floor((float) $v) == $v ? number_format((float) $v, 0, ',', "\u{202F}") : rtrim(rtrim(number_format((float) $v, 2, ',', "\u{202F}"), '0'), ',');
    }
}
