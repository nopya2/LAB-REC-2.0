<?php

declare(strict_types=1);

namespace App\Statistiques;

use App\Couverture\CalculCouverture;
use App\Entity\Appareil;
use App\Entity\AvisRedevance;
use App\Repository\DiffusionRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Données de la carte des lieux du tableau de bord, en une requête : pour chaque lieu actif, les diffusions
 * de la période, la couverture d'écoute, les impayés à ce jour et l'état de ses téléphones.
 */
final class CarteLieux
{
    /** Au-delà, la couverture n'est pas calculée (même limite que /api/stats/couverture). */
    private const COUVERTURE_MAX_JOURS = 92;

    public function __construct(
        private readonly Connection $db,
        private readonly DiffusionRepository $diffusions,
        private readonly CalculCouverture $couverture,
    ) {
    }

    /**
     * @return array{lieux: list<array<string, mixed>>, couvertureCalculee: bool}
     */
    public function calculer(FiltreStats $f, \DateTimeImmutable $debut, \DateTimeImmutable $fin, \DateTimeZone $tz): array
    {
        $lieux = $this->db->fetchAllAssociative(
            'SELECT id, nom, type, ville, quartier, latitude, longitude FROM lieu WHERE actif = true ORDER BY nom',
        );

        $diffusions = [];
        foreach ($this->diffusions->parLieu($f, 5000) as $d) {
            $diffusions[$d['lieuId']] = $d;
        }

        $couvertureCalculee = $fin->getTimestamp() - $debut->getTimestamp() <= self::COUVERTURE_MAX_JOURS * 86400;
        $couverture = [];
        if ($couvertureCalculee) {
            foreach ($this->couverture->calculer($debut, $fin, $tz) as $c) {
                $couverture[$c['lieu']['id']] = $c;
            }
        }

        $redevances = $this->redevances();
        $appareils = $this->appareils();

        $resultat = [];
        foreach ($lieux as $l) {
            $id = (int) $l['id'];
            $d = $diffusions[$id] ?? null;
            $c = $couverture[$id] ?? null;
            $tel = $appareils[$id] ?? [];
            $resultat[] = [
                'id' => $id,
                'nom' => $l['nom'],
                'type' => $l['type'],
                'ville' => $l['ville'],
                'quartier' => $l['quartier'],
                'latitude' => $l['latitude'] !== null ? (float) $l['latitude'] : null,
                'longitude' => $l['longitude'] !== null ? (float) $l['longitude'] : null,
                'diffusions' => $d['diffusions'] ?? 0,
                'oeuvres' => $d['oeuvres'] ?? 0,
                'couverture' => $c === null ? null : [
                    'taux' => $c['taux'],
                    'horairesDefinis' => $c['horairesDefinis'],
                    'minutesCouvertes' => $c['minutesCouvertes'],
                    'minutesOuverture' => $c['minutesOuverture'],
                ],
                'redevance' => $redevances[$id] ?? ['reste' => 0.0, 'nbImpayes' => 0, 'nbRetard' => 0, 'dernierAvis' => null],
                'etatTelephone' => self::etatGlobal($tel),
                'appareils' => $tel,
            ];
        }

        return ['lieux' => $resultat, 'couvertureCalculee' => $couvertureCalculee];
    }

    /**
     * Impayés à ce jour (indépendants de la période) et dernier avis de chaque lieu.
     *
     * @return array<int, array{reste: float, nbImpayes: int, nbRetard: int, dernierAvis: ?array<string, mixed>}>
     */
    private function redevances(): array
    {
        $parLieu = [];
        $rows = $this->db->fetchAllAssociative(
            'SELECT lieu_id,
                    SUM(GREATEST(0, montant_total_centimes + penalites_centimes - montant_paye_centimes)) AS reste,
                    COUNT(*) FILTER (WHERE montant_total_centimes + penalites_centimes > montant_paye_centimes) AS nb_impayes,
                    COUNT(*) FILTER (WHERE statut = :retard) AS nb_retard
               FROM avis_redevance
              WHERE statut IN (:encaissables)
              GROUP BY lieu_id',
            ['retard' => AvisRedevance::EN_RETARD, 'encaissables' => AvisRedevance::ENCAISSABLES],
            ['encaissables' => ArrayParameterType::STRING],
        );
        foreach ($rows as $r) {
            $parLieu[(int) $r['lieu_id']] = [
                'reste' => ((int) $r['reste']) / 100,
                'nbImpayes' => (int) $r['nb_impayes'],
                'nbRetard' => (int) $r['nb_retard'],
                'dernierAvis' => null,
            ];
        }

        $derniers = $this->db->fetchAllAssociative(
            'SELECT DISTINCT ON (lieu_id) lieu_id, id, numero, statut, periode_debut, periode_fin, devise
               FROM avis_redevance
              WHERE statut <> :annule
              ORDER BY lieu_id, periode_debut DESC, id DESC',
            ['annule' => AvisRedevance::ANNULE],
        );
        foreach ($derniers as $a) {
            $id = (int) $a['lieu_id'];
            $parLieu[$id] ??= ['reste' => 0.0, 'nbImpayes' => 0, 'nbRetard' => 0, 'dernierAvis' => null];
            $parLieu[$id]['dernierAvis'] = [
                'id' => (int) $a['id'],
                'numero' => $a['numero'],
                'statut' => $a['statut'],
                'periodeDebut' => substr((string) $a['periode_debut'], 0, 10),
                'periodeFin' => substr((string) $a['periode_fin'], 0, 10),
                'devise' => $a['devise'],
            ];
        }

        return $parLieu;
    }

    /** @return array<int, list<array{id: int, nom: string, etat: string, dernierSignal: ?string}>> */
    private function appareils(): array
    {
        $parLieu = [];
        $rows = $this->db->fetchAllAssociative(
            'SELECT id, lieu_id, COALESCE(nom, modele, identifiant) AS nom, etat, dernier_signal
               FROM appareil WHERE lieu_id IS NOT NULL AND actif = true ORDER BY id',
        );
        foreach ($rows as $r) {
            $parLieu[(int) $r['lieu_id']][] = [
                'id' => (int) $r['id'],
                'nom' => (string) $r['nom'],
                'etat' => (string) $r['etat'],
                'dernierSignal' => $r['dernier_signal'] !== null ? (new \DateTimeImmutable((string) $r['dernier_signal'], new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null,
            ];
        }

        return $parLieu;
    }

    /**
     * Un seul état par lieu pour la carte : en écoute si un téléphone écoute, sinon inactif (panne probable),
     * sinon arrêté, sinon jamais suivi ; « aucun » sans téléphone affecté.
     *
     * @param list<array{etat: string}> $appareils
     */
    public static function etatGlobal(array $appareils): string
    {
        if ($appareils === []) {
            return 'aucun';
        }
        $etats = array_column($appareils, 'etat');
        foreach ([Appareil::ACTIF, Appareil::INACTIF, Appareil::ARRETE] as $etat) {
            if (\in_array($etat, $etats, true)) {
                return $etat;
            }
        }

        return Appareil::INCONNU;
    }
}
