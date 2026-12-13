<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Repartition;
use App\Redevance\RepartitionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Répartitions des encaissements aux ayants droit. Lecture : GET /api/repartitions, /api/repartitions/{id} (API Platform).
 * Création, recalcul, validation et suppression d'un brouillon : administrateur.
 */
final class RepartitionController extends AbstractController
{
    use LectureRequete;

    public function __construct(private readonly RepartitionService $service)
    {
    }

    /** Corps : {du, au} : dates de paiement (incluses) des encaissements à répartir. */
    #[Route('/api/repartitions', name: 'repartition_creer', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function creer(Request $r): JsonResponse
    {
        $c = $this->corps($r);
        $rep = $this->service->creer($this->jourObligatoire($c['du'] ?? null, 'Du'), $this->jourObligatoire($c['au'] ?? null, 'Au'), $this->utilisateur());

        return $this->repartition($rep, 201);
    }

    #[Route('/api/repartitions/{id}/recalculer', name: 'repartition_recalculer', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function recalculer(Repartition $rep): JsonResponse
    {
        $this->service->recalculer($rep);

        return $this->repartition($rep);
    }

    #[Route('/api/repartitions/{id}/valider', name: 'repartition_valider', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function valider(Repartition $rep): JsonResponse
    {
        $this->service->valider($rep);

        return $this->repartition($rep);
    }

    #[Route('/api/repartitions/{id}', name: 'repartition_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function supprimer(Repartition $rep): Response
    {
        $this->service->supprimer($rep);

        return new Response(null, 204);
    }

    /** Détail ligne par ligne (œuvre, ayant droit, rôle, clé, montant ; ayant droit vide = compte d'attente). */
    #[Route('/api/repartitions/{id}/lignes', name: 'repartition_lignes', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_AGENT')]
    public function lignes(Repartition $rep): JsonResponse
    {
        return $this->json($this->service->lignes($rep));
    }

    /** Montant à reverser à chaque ayant droit pour cette répartition. */
    #[Route('/api/repartitions/{id}/beneficiaires', name: 'repartition_beneficiaires', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_AGENT')]
    public function beneficiaires(Repartition $rep): JsonResponse
    {
        return $this->json($this->service->beneficiaires($rep));
    }

    /** Montants dus aux ayants droit, toutes répartitions validées confondues (filtres du/au sur les encaissements). */
    #[Route('/api/redevances/beneficiaires', name: 'redevances_beneficiaires', methods: ['GET'])]
    #[IsGranted('ROLE_AGENT')]
    public function tousBeneficiaires(Request $r): JsonResponse
    {
        return $this->json($this->service->beneficiaires(null, $this->jourFacultatif($r->query->get('du'), 'Du'), $this->jourFacultatif($r->query->get('au'), 'Au')));
    }

    /** CSV des reversements d'une répartition : une ligne par ayant droit, œuvre et rôle. */
    #[Route('/api/export/repartitions/{id}/reversements.csv', name: 'export_reversements', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_AGENT')]
    public function reversementsCsv(Repartition $rep): StreamedResponse
    {
        $lignes = $this->service->lignes($rep);
        $reponse = new StreamedResponse(static function () use ($lignes, $rep) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ayant_droit', 'role', 'cle_pct', 'oeuvre', 'avis', 'lieu', 'origine', 'diffusions', 'montant_'.strtolower($rep->getDevise())], ';', '"', '');
            foreach ($lignes as $l) {
                fputcsv($out, [
                    $l['ayantDroit'] ?? 'Compte d\'attente', $l['role'], $l['part'] !== null ? str_replace('.', ',', (string) $l['part']) : '',
                    $l['oeuvre'], $l['numeroAvis'], $l['lieu'], $l['origine'], $l['nbDiffusions'], str_replace('.', ',', (string) $l['montant']),
                ], ';', '"', '');
            }
            fclose($out);
        });
        $reponse->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $reponse->headers->set('Content-Disposition', \sprintf('attachment; filename="labrec-reversements-%s-%s.csv"', $rep->getEncaisseDu()->format('Ymd'), $rep->getEncaisseAu()->format('Ymd')));

        return $reponse;
    }

    private function repartition(Repartition $rep, int $statut = 200): JsonResponse
    {
        return $this->json($rep, $statut, [], ['groups' => ['repartition:read']]);
    }
}
