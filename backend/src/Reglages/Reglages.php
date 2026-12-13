<?php

declare(strict_types=1);

namespace App\Reglages;

use App\Comptage\ParametresComptage;
use App\Entity\Reglage;
use App\Reconnaissance\Seuils;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Paramètres réglables à chaud depuis le backoffice (table « reglage »),
 * avec des valeurs par défaut issues de la calibration (voir docs/fingerprint-spec.md).
 */
final class Reglages implements ResetInterface
{
    /** @var array<string,array{type:string,defaut:int|float,min:int|float,max:int|float,libelle:string}> */
    public const DEFINITIONS = [
        'match.score_min' => [
            'type' => 'int', 'defaut' => 15, 'min' => 3, 'max' => 500,
            'libelle' => 'Score minimal : nombre de hashes alignés pour accepter une reconnaissance',
        ],
        'match.marge_min' => [
            'type' => 'float', 'defaut' => 2.0, 'min' => 1.0, 'max' => 20.0,
            'libelle' => 'Marge minimale : le meilleur score doit valoir au moins N fois le 2e',
        ],
        'comptage.ecart_max_secondes' => [
            'type' => 'int', 'defaut' => 45, 'min' => 6, 'max' => 600,
            'libelle' => 'Silence maximal (s) entre deux détections d\'une même diffusion',
        ],
        'comptage.tolerance_duree_secondes' => [
            'type' => 'int', 'defaut' => 30, 'min' => 0, 'max' => 600,
            'libelle' => 'Tolérance (s) au-delà de la durée du titre avant de compter une rediffusion',
        ],
        'comptage.detections_min' => [
            'type' => 'int', 'defaut' => 2, 'min' => 1, 'max' => 50,
            'libelle' => 'Nombre minimal de détections pour qu\'une diffusion soit comptée dans les statistiques',
        ],
        'facturation.delai_paiement_jours' => [
            'type' => 'int', 'defaut' => 30, 'min' => 0, 'max' => 180,
            'libelle' => 'Délai de paiement (jours) entre l\'émission d\'un avis et son échéance',
        ],
        'facturation.penalite_taux_mensuel_pct' => [
            'type' => 'float', 'defaut' => 2.0, 'min' => 0.0, 'max' => 20.0,
            'libelle' => 'Pénalité de retard (%) du principal restant dû, par mois de retard entamé',
        ],
        'facturation.penalite_plafond_pct' => [
            'type' => 'float', 'defaut' => 20.0, 'min' => 0.0, 'max' => 100.0,
            'libelle' => 'Plafond des pénalités (%) du montant de l\'avis',
        ],
        'repartition.frais_gestion_pct' => [
            'type' => 'float', 'defaut' => 15.0, 'min' => 0.0, 'max' => 50.0,
            'libelle' => 'Frais de gestion (%) prélevés sur les encaissements avant répartition',
        ],
        'surveillance.delai_inactivite_min' => [
            'type' => 'int', 'defaut' => 10, 'min' => 2, 'max' => 1440,
            'libelle' => 'Délai (min) sans signal de vie avant qu\'un appareil en écoute soit signalé inactif',
        ],
    ];

    /** @var array<string,int|float>|null */
    private ?array $cache = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string,int|float> */
    public function tous(): array
    {
        if ($this->cache === null) {
            $valeurs = [];
            foreach (self::DEFINITIONS as $cle => $def) {
                $valeurs[$cle] = $def['defaut'];
            }
            foreach ($this->em->getRepository(Reglage::class)->findAll() as $r) {
                if (isset(self::DEFINITIONS[$r->getCle()])) {
                    $valeurs[$r->getCle()] = self::convertir($r->getCle(), $r->getValeur());
                }
            }
            $this->cache = $valeurs;
        }

        return $this->cache;
    }

    /** Appelé par Messenger entre deux messages : le worker relit les réglages modifiés entre-temps. */
    public function reset(): void
    {
        $this->cache = null;
    }

    public function get(string $cle): int|float
    {
        return $this->tous()[$cle] ?? throw new \InvalidArgumentException("Réglage inconnu : $cle");
    }

    /**
     * @param array<string,mixed> $valeurs
     *
     * @return list<string> erreurs de validation (vide si tout est enregistré)
     */
    public function modifier(array $valeurs): array
    {
        $erreurs = [];
        foreach ($valeurs as $cle => $v) {
            $def = self::DEFINITIONS[$cle] ?? null;
            if ($def === null) {
                $erreurs[] = "Réglage inconnu : $cle";
                continue;
            }
            if (!is_numeric($v) || $v < $def['min'] || $v > $def['max']) {
                $erreurs[] = sprintf('%s doit être compris entre %s et %s.', $cle, $def['min'], $def['max']);
            }
        }
        if ($erreurs !== []) {
            return $erreurs;
        }
        $repo = $this->em->getRepository(Reglage::class);
        foreach ($valeurs as $cle => $v) {
            $r = $repo->find($cle);
            $texte = (string) self::convertir($cle, (string) $v);
            if ($r === null) {
                $this->em->persist(new Reglage($cle, $texte));
            } else {
                $r->setValeur($texte);
            }
        }
        $this->em->flush();
        $this->cache = null;

        return [];
    }

    public function seuils(): Seuils
    {
        return new Seuils((int) $this->get('match.score_min'), (float) $this->get('match.marge_min'));
    }

    public function comptage(): ParametresComptage
    {
        return new ParametresComptage((int) $this->get('comptage.ecart_max_secondes'), (int) $this->get('comptage.tolerance_duree_secondes'));
    }

    public function detectionsMin(): int
    {
        return (int) $this->get('comptage.detections_min');
    }

    public function delaiPaiementJours(): int
    {
        return (int) $this->get('facturation.delai_paiement_jours');
    }

    public function penaliteTauxMensuelPct(): float
    {
        return (float) $this->get('facturation.penalite_taux_mensuel_pct');
    }

    public function penalitePlafondPct(): float
    {
        return (float) $this->get('facturation.penalite_plafond_pct');
    }

    public function fraisGestionPct(): float
    {
        return (float) $this->get('repartition.frais_gestion_pct');
    }

    public function delaiInactiviteMinutes(): int
    {
        return (int) $this->get('surveillance.delai_inactivite_min');
    }

    private static function convertir(string $cle, string $v): int|float
    {
        return self::DEFINITIONS[$cle]['type'] === 'int' ? (int) round((float) $v) : (float) $v;
    }
}
