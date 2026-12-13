<?php

declare(strict_types=1);

namespace App\Redevance;

use App\Entity\AvisRedevance;
use Doctrine\DBAL\Connection;

/**
 * Tableau de bord financier : dû, encaissé, reste et retard, par statut, zone, type d'établissement et mois.
 * Porte sur les avis émis (annulés et « à émettre » exclus des montants) dont la période commence entre du et au.
 */
final class SyntheseRedevances
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed> */
    public function calculer(?\DateTimeImmutable $du, ?\DateTimeImmutable $au): array
    {
        [$w, $p] = $this->filtre($du, $au);
        $emis = "a.statut NOT IN ('a_emettre', 'annule')";
        $du_ = 'a.montant_total_centimes + a.penalites_centimes';
        $reste = "GREATEST(0, $du_ - a.montant_paye_centimes)";

        $k = $this->db->fetchAssociative(
            "SELECT COALESCE(SUM(CASE WHEN $emis THEN $du_ END), 0) AS du,
                    COALESCE(SUM(CASE WHEN $emis THEN a.montant_paye_centimes END), 0) AS encaisse,
                    COALESCE(SUM(CASE WHEN $emis THEN $reste END), 0) AS reste,
                    COALESCE(SUM(CASE WHEN a.statut = 'en_retard' THEN $reste END), 0) AS retard,
                    COALESCE(SUM(CASE WHEN $emis THEN a.penalites_centimes END), 0) AS penalites,
                    COALESCE(SUM(CASE WHEN a.statut = 'a_emettre' THEN a.montant_total_centimes END), 0) AS a_emettre,
                    COUNT(*) FILTER (WHERE $emis) AS nb_emis,
                    COUNT(*) FILTER (WHERE a.statut = 'en_retard') AS nb_retard,
                    COUNT(*) FILTER (WHERE a.statut = 'a_emettre') AS nb_a_emettre
             FROM avis_redevance a JOIN lieu l ON l.id = a.lieu_id WHERE $w",
            $p,
        ) ?: [];

        $parStatut = [];
        foreach ($this->db->fetchAllAssociative("SELECT a.statut, COUNT(*) AS n, COALESCE(SUM(a.montant_total_centimes + a.penalites_centimes), 0) AS montant FROM avis_redevance a JOIN lieu l ON l.id = a.lieu_id WHERE $w GROUP BY a.statut", $p) as $r) {
            $parStatut[$r['statut']] = ['nombre' => (int) $r['n'], 'montant' => self::u($r['montant'])];
        }
        foreach (AvisRedevance::STATUTS as $s) {
            $parStatut[$s] ??= ['nombre' => 0, 'montant' => 0.0];
        }

        $groupe = fn (string $expr, bool $chronologique = false) => array_map(static fn (array $r) => [
            'cle' => $r['cle'],
            'du' => self::u($r['du']),
            'encaisse' => self::u($r['encaisse']),
            'reste' => self::u($r['reste']),
            'retard' => self::u($r['retard']),
            'avis' => (int) $r['n'],
        ], $this->db->fetchAllAssociative(
            "SELECT $expr AS cle, COALESCE(SUM($du_), 0) AS du, COALESCE(SUM(a.montant_paye_centimes), 0) AS encaisse,
                    COALESCE(SUM($reste), 0) AS reste, COALESCE(SUM(CASE WHEN a.statut = 'en_retard' THEN $reste END), 0) AS retard, COUNT(*) AS n
             FROM avis_redevance a JOIN lieu l ON l.id = a.lieu_id WHERE $w AND $emis GROUP BY 1 ORDER BY ".($chronologique ? '1' : 'du DESC, 1'),
            $p,
        ));

        $du = (int) ($k['du'] ?? 0);
        $encaisse = (int) ($k['encaisse'] ?? 0);

        return [
            'devise' => 'XAF',
            'kpis' => [
                'du' => self::u($du),
                'encaisse' => self::u($encaisse),
                'reste' => self::u($k['reste'] ?? 0),
                'retard' => self::u($k['retard'] ?? 0),
                'penalites' => self::u($k['penalites'] ?? 0),
                'aEmettre' => self::u($k['a_emettre'] ?? 0),
                'tauxRecouvrement' => $du > 0 ? round($encaisse / $du * 100, 1) : null,
                'nbEmis' => (int) ($k['nb_emis'] ?? 0),
                'nbRetard' => (int) ($k['nb_retard'] ?? 0),
                'nbAEmettre' => (int) ($k['nb_a_emettre'] ?? 0),
            ],
            'parStatut' => $parStatut,
            'parZone' => $groupe("COALESCE(NULLIF(a.lieu_snapshot->>'ville', ''), l.ville, 'Non renseignée')"),
            'parType' => $groupe("COALESCE(a.lieu_snapshot->>'type', l.type)"),
            'parMois' => $groupe("to_char(a.periode_debut, 'YYYY-MM')", true),
        ];
    }

    /**
     * Avis filtrés pour l'export CSV.
     *
     * @return list<array<string, mixed>>
     */
    public function avis(?\DateTimeImmutable $du, ?\DateTimeImmutable $au, ?string $statut): array
    {
        [$w, $p] = $this->filtre($du, $au);
        if ($statut !== null && $statut !== '') {
            $w .= ' AND a.statut = :statut';
            $p['statut'] = $statut;
        }

        return $this->db->fetchAllAssociative(
            "SELECT a.id, a.numero, a.statut, a.periodicite, a.periode_debut, a.periode_fin, a.date_emission, a.date_echeance,
                    l.nom AS lieu, l.type, l.ville, l.quartier, b.nom AS bareme, v.numero AS version, a.nb_diffusions,
                    a.montant_base_centimes, a.montant_total_centimes, a.penalites_centimes, a.montant_paye_centimes, a.devise, a.motif_annulation
             FROM avis_redevance a JOIN lieu l ON l.id = a.lieu_id JOIN bareme_version v ON v.id = a.bareme_version_id JOIN bareme b ON b.id = v.bareme_id
             WHERE $w ORDER BY a.periode_debut DESC, a.numero NULLS LAST, l.nom",
            $p,
        );
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function filtre(?\DateTimeImmutable $du, ?\DateTimeImmutable $au): array
    {
        $w = ['1 = 1'];
        $p = [];
        if ($du !== null) {
            $w[] = 'a.periode_debut >= :du';
            $p['du'] = $du->format('Y-m-d');
        }
        if ($au !== null) {
            $w[] = 'a.periode_debut <= :au';
            $p['au'] = $au->format('Y-m-d');
        }

        return [implode(' AND ', $w), $p];
    }

    private static function u(int|string|null $centimes): float
    {
        return Argent::enUnites((int) $centimes) ?? 0.0;
    }
}
