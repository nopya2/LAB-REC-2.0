<?php

declare(strict_types=1);

namespace App\Controller;

use App\Redevance\RepartitionService;
use App\Redevance\SyntheseRedevances;
use App\Statistiques\Fuseau;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Tableau de bord financier des redevances et ses exports (filtres du/au sur le début de période des avis). */
#[IsGranted('ROLE_AGENT')]
final class SyntheseRedevancesController extends AbstractController
{
    use LectureRequete;

    private const STATUTS = [
        'a_emettre' => 'À émettre', 'emis' => 'Émis', 'paye_partiellement' => 'Payé partiellement',
        'paye' => 'Payé', 'en_retard' => 'En retard', 'annule' => 'Annulé',
    ];

    public function __construct(
        private readonly SyntheseRedevances $synthese,
        private readonly RepartitionService $repartitions,
        private readonly Fuseau $fuseau,
    ) {
    }

    #[Route('/api/redevances/synthese', name: 'redevances_synthese', methods: ['GET'])]
    public function synthese(Request $r): JsonResponse
    {
        [$du, $au] = $this->bornes($r);

        return $this->json($this->synthese->calculer($du, $au) + [
            'reversements' => $this->repartitions->beneficiaires(),
        ]);
    }

    #[Route('/api/export/avis.csv', name: 'export_avis_csv', methods: ['GET'])]
    public function avisCsv(Request $r): StreamedResponse
    {
        [$du, $au] = $this->bornes($r);
        $lignes = $this->synthese->avis($du, $au, $r->query->getString('statut') ?: null);
        $f = static fn (mixed $c) => $c === null ? '' : str_replace('.', ',', (string) ((int) $c / 100));
        $reponse = new StreamedResponse(static function () use ($lignes, $f) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['numero', 'statut', 'periodicite', 'periode_debut', 'periode_fin', 'date_emission', 'date_echeance', 'lieu', 'type', 'ville', 'quartier',
                'bareme', 'version', 'diffusions', 'base', 'montant', 'penalites', 'paye', 'reste', 'devise', 'motif_annulation'], ';', '"', '');
            foreach ($lignes as $l) {
                $reste = $l['statut'] === 'annule' ? 0 : max(0, (int) $l['montant_total_centimes'] + (int) $l['penalites_centimes'] - (int) $l['montant_paye_centimes']);
                fputcsv($out, [
                    $l['numero'], self::STATUTS[$l['statut']] ?? $l['statut'], $l['periodicite'], $l['periode_debut'], $l['periode_fin'], $l['date_emission'], $l['date_echeance'],
                    $l['lieu'], $l['type'], $l['ville'], $l['quartier'], $l['bareme'], 'v'.$l['version'], $l['nb_diffusions'],
                    $f($l['montant_base_centimes']), $f($l['montant_total_centimes']), $f($l['penalites_centimes']), $f($l['montant_paye_centimes']), $f($reste),
                    $l['devise'], $l['motif_annulation'],
                ], ';', '"', '');
            }
            fclose($out);
        });
        $reponse->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $reponse->headers->set('Content-Disposition', 'attachment; filename="labrec-avis-'.$this->suffixe($du, $au).'.csv"');

        return $reponse;
    }

    #[Route('/api/export/redevances.pdf', name: 'export_redevances_pdf', methods: ['GET'])]
    public function synthesePdf(Request $r): Response
    {
        [$du, $au] = $this->bornes($r);
        $html = $this->renderView('redevances/synthese.html.twig', [
            's' => $this->synthese->calculer($du, $au),
            'reversements' => $this->repartitions->beneficiaires(),
            'du' => $du,
            'au' => $au,
            'statuts' => self::STATUTS,
            'genereLe' => new \DateTimeImmutable('now', $this->fuseau->tz),
            'utilisateur' => $this->utilisateur(),
        ]);

        return new Response(AvisController::rendrePdf($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="labrec-redevances-'.$this->suffixe($du, $au).'.pdf"',
        ]);
    }

    /** @return array{0:?\DateTimeImmutable,1:?\DateTimeImmutable} */
    private function bornes(Request $r): array
    {
        return [$this->jourFacultatif($r->query->get('du'), 'Du'), $this->jourFacultatif($r->query->get('au'), 'Au')];
    }

    private function suffixe(?\DateTimeImmutable $du, ?\DateTimeImmutable $au): string
    {
        return ($du?->format('Ymd') ?? 'debut').'-'.($au?->format('Ymd') ?? $this->fuseau->aujourdhui()->format('Ymd'));
    }
}
