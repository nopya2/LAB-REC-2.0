<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Oeuvre;
use App\Entity\Repartition;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Ce qu'une œuvre a rapporté : lignes des répartitions validées, par ayant droit et par répartition.
 * Les lignes sans ayant droit sont la part restée au compte d'attente (clés incomplètes au moment du calcul).
 */
#[IsGranted('ROLE_AGENT')]
final class OeuvreRevenusController extends AbstractController
{
    public function __construct(private readonly Connection $db)
    {
    }

    #[Route('/api/oeuvres/{id}/revenus', name: 'oeuvre_revenus', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function revenus(Oeuvre $oeuvre): JsonResponse
    {
        $p = ['oeuvre' => $oeuvre->getId(), 'validee' => Repartition::VALIDEE];

        $parAyant = $this->db->fetchAllAssociative(
            'SELECT a.id, a.nom, l.role, SUM(l.montant_centimes) AS montant, SUM(l.nb_diffusions) AS diffusions
               FROM repartition_ligne l JOIN repartition r ON r.id = l.repartition_id
               LEFT JOIN ayant_droit a ON a.id = l.ayant_droit_id
              WHERE l.oeuvre_id = :oeuvre AND r.statut = :validee
              GROUP BY a.id, a.nom, l.role
              ORDER BY montant DESC',
            $p,
        );
        $parRepartition = $this->db->fetchAllAssociative(
            'SELECT r.id, r.encaisse_du, r.encaisse_au, r.validee_le, SUM(l.montant_centimes) AS montant
               FROM repartition_ligne l JOIN repartition r ON r.id = l.repartition_id
              WHERE l.oeuvre_id = :oeuvre AND r.statut = :validee
              GROUP BY r.id, r.encaisse_du, r.encaisse_au, r.validee_le
              ORDER BY r.encaisse_du DESC',
            $p,
        );
        $brouillon = (int) $this->db->fetchOne(
            'SELECT COALESCE(SUM(l.montant_centimes), 0) FROM repartition_ligne l JOIN repartition r ON r.id = l.repartition_id
              WHERE l.oeuvre_id = :oeuvre AND r.statut <> :validee',
            $p,
        );

        $unites = static fn ($c): float => ((int) $c) / 100;
        $ayants = array_map(static fn (array $r) => [
            'ayantDroit' => $r['id'] === null ? null : ['id' => (int) $r['id'], 'nom' => $r['nom']],
            'role' => $r['role'],
            'montant' => $unites($r['montant']),
        ], $parAyant);

        return $this->json([
            'devise' => 'XAF',
            'total' => array_sum(array_column($ayants, 'montant')),
            'attente' => array_sum(array_map(static fn ($a) => $a['ayantDroit'] === null ? $a['montant'] : 0, $ayants)),
            'brouillon' => $unites($brouillon),
            'parAyantDroit' => $ayants,
            'parRepartition' => array_map(static fn (array $r) => [
                'id' => (int) $r['id'],
                'encaisseDu' => substr((string) $r['encaisse_du'], 0, 10),
                'encaisseAu' => substr((string) $r['encaisse_au'], 0, 10),
                'valideeLe' => $r['validee_le'] !== null ? substr((string) $r['validee_le'], 0, 10) : null,
                'montant' => $unites($r['montant']),
            ], $parRepartition),
        ]);
    }
}
