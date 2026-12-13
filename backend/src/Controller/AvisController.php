<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AvisRedevance;
use App\Entity\Lieu;
use App\Entity\Paiement;
use App\Redevance\Argent;
use App\Redevance\GestionAvis;
use App\Redevance\Periode;
use App\Redevance\RegleMetierException;
use App\Statistiques\Fuseau;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Actions sur les avis de redevance. Lecture et filtres : GET /api/avis, GET /api/avis/{id} (API Platform).
 * Rôles : l'agent consulte et enregistre les paiements ; l'administrateur génère, émet, recalcule et annule.
 */
final class AvisController extends AbstractController
{
    use LectureRequete;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly GestionAvis $gestion,
        private readonly Fuseau $fuseau,
    ) {
    }

    /** Corps : {periode: "2026-11" (mois clos), lieu?: id, simulation?: bool}. Crée ou recalcule les avis non émis. */
    #[Route('/api/avis/generer', name: 'avis_generer', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function generer(Request $r): JsonResponse
    {
        $c = $this->corps($r);
        try {
            $mois = Periode::depuisCode((string) ($c['periode'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            throw new RegleMetierException($e->getMessage());
        }
        if ($mois->periodicite !== Periode::MENSUELLE) {
            throw new RegleMetierException('Indiquez un mois clos (ex. 2026-11).');
        }
        if ($mois->fin >= $this->fuseau->aujourdhui()) {
            throw new RegleMetierException(\sprintf('Le mois de %s n\'est pas encore clos.', $mois->libelle()));
        }
        $lieu = !empty($c['lieu']) ? ($this->em->find(Lieu::class, (int) $c['lieu']) ?? throw new RegleMetierException('Lieu introuvable.')) : null;
        $rapport = $this->gestion->generer($mois, $lieu, (bool) ($c['simulation'] ?? false));

        return $this->json(['periode' => $mois->code(), 'simulation' => (bool) ($c['simulation'] ?? false), 'lignes' => $rapport]);
    }

    #[Route('/api/avis/{id}/recalculer', name: 'avis_recalculer', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function recalculer(AvisRedevance $avis): JsonResponse
    {
        if ($avis->getStatut() !== AvisRedevance::A_EMETTRE) {
            throw new RegleMetierException('Un avis émis n\'est jamais recalculé.');
        }
        $this->gestion->recalculer($avis);

        return $this->avis($avis);
    }

    #[Route('/api/avis/{id}/emettre', name: 'avis_emettre', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function emettre(AvisRedevance $avis): JsonResponse
    {
        $this->gestion->emettre($avis, $this->fuseau->aujourdhui(), $this->utilisateur());

        return $this->avis($avis);
    }

    /** Corps : {ids: [1, 2, …]}. Émet les avis « à émettre » dans l'ordre donné. */
    #[Route('/api/avis/emettre', name: 'avis_emettre_lot', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function emettreLot(Request $r): JsonResponse
    {
        $ids = array_map('intval', (array) ($this->corps($r)['ids'] ?? []));
        $emis = [];
        foreach ($ids as $id) {
            $a = $this->em->find(AvisRedevance::class, $id);
            if ($a !== null && $a->getStatut() === AvisRedevance::A_EMETTRE) {
                $this->gestion->emettre($a, $this->fuseau->aujourdhui(), $this->utilisateur());
                $emis[] = ['id' => $a->getId(), 'numero' => $a->getNumero()];
            }
        }

        return $this->json(['emis' => $emis]);
    }

    /** Corps : {motif}. Le numéro reste attribué (pas de trou dans la numérotation). */
    #[Route('/api/avis/{id}/annuler', name: 'avis_annuler', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function annuler(AvisRedevance $avis, Request $r): JsonResponse
    {
        $this->gestion->annuler($avis, (string) ($this->corps($r)['motif'] ?? ''));

        return $this->avis($avis);
    }

    /** Corps : {date (AAAA-MM-JJ), montant (XAF), moyen: especes|mobile_money|virement, reference?, commentaire?}. */
    #[Route('/api/avis/{id}/paiements', name: 'avis_paiement', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_AGENT')]
    public function payer(AvisRedevance $avis, Request $r): JsonResponse
    {
        $c = $this->corps($r);
        $montant = $c['montant'] ?? null;
        if (!is_numeric($montant)) {
            throw new RegleMetierException('Montant obligatoire.');
        }
        $this->gestion->enregistrerPaiement(
            $avis,
            $this->jourFacultatif($c['date'] ?? null, 'Date du paiement') ?? $this->fuseau->aujourdhui(),
            (int) Argent::versCentimes($montant),
            (string) ($c['moyen'] ?? ''),
            isset($c['reference']) ? trim((string) $c['reference']) : null,
            isset($c['commentaire']) ? trim((string) $c['commentaire']) : null,
            $this->utilisateur(),
            $this->fuseau->aujourdhui(),
        );

        return $this->avis($avis, 201);
    }

    /** Corps : {motif}. Impossible une fois le paiement réparti aux ayants droit. */
    #[Route('/api/paiements/{id}/annuler', name: 'paiement_annuler', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function annulerPaiement(Paiement $p, Request $r): JsonResponse
    {
        $this->gestion->annulerPaiement($p, (string) ($this->corps($r)['motif'] ?? ''), $this->fuseau->aujourdhui());

        return $this->avis($p->getAvis());
    }

    /** Avis au format PDF (aux couleurs de la charte). */
    #[Route('/api/avis/{id}/pdf', name: 'avis_pdf', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_AGENT')]
    public function pdf(AvisRedevance $avis): Response
    {
        $html = $this->renderView('redevances/avis.html.twig', [
            'avis' => $avis,
            'periode' => Periode::contenant($avis->getPeriodicite(), $avis->getPeriodeDebut()),
            'lieu' => $avis->getLieuSnapshot(),
            'paiements' => array_filter($avis->getPaiements()->toArray(), static fn (Paiement $p) => !$p->isAnnule()),
            'moyens' => Paiement::MOYENS,
            'genereLe' => new \DateTimeImmutable('now', $this->fuseau->tz),
        ]);
        $nom = ($avis->getNumero() ?? 'avis-brouillon-'.$avis->getId()).'.pdf';

        return new Response(self::rendrePdf($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nom.'"',
        ]);
    }

    public static function rendrePdf(string $html, string $orientation = 'portrait'): string
    {
        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', $orientation);
        $pdf->render();

        return (string) $pdf->output();
    }

    private function avis(AvisRedevance $a, int $statut = 200): JsonResponse
    {
        return $this->json($a, $statut, [], ['groups' => ['avis:read']]);
    }
}
