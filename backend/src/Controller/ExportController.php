<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Diffusion;
use App\Entity\Lieu;
use App\Entity\Oeuvre;
use App\Entity\Referentiel;
use App\Reglages\Reglages;
use App\Repository\DetectionRepository;
use App\Repository\DiffusionRepository;
use App\Statistiques\CriteresJournal;
use App\Statistiques\FiltreStats;
use App\Statistiques\Fuseau;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Exports pour la répartition des droits : CSV détaillé et rapport PDF. */
#[IsGranted('ROLE_AGENT')]
#[Route('/api/export', name: 'export_')]
final class ExportController extends AbstractController
{
    public function __construct(
        private readonly DiffusionRepository $diffusions,
        private readonly DetectionRepository $detections,
        private readonly Reglages $reglages,
        private readonly EntityManagerInterface $em,
        private readonly Fuseau $fuseau,
    ) {
    }

    /** Une ligne par diffusion, séparateur « ; » et BOM UTF-8 pour Excel. */
    #[Route('/diffusions.csv', name: 'csv', methods: ['GET'])]
    public function csv(Request $r): StreamedResponse
    {
        $f = FiltreStats::depuisRequete($r, $this->reglages->detectionsMin(), $this->fuseau->tz);
        $criteres = CriteresJournal::depuisRequete($r);
        $libelles = [];
        foreach ($this->em->getRepository(Referentiel::class)->findAll() as $ref) {
            $libelles[$ref->getType().':'.$ref->getCode()] = $ref->getLibelle();
        }
        $reponse = new StreamedResponse(function () use ($f, $criteres, $libelles) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'diffusion_id', 'date', 'heure_debut', 'heure_fin', 'duree_s', 'titre', 'artiste', 'isrc', 'origine', 'genre', 'langue',
                'ayants_droit', 'lieu', 'type_lieu', 'ville', 'exploitant', 'appareil', 'nb_detections', 'confiance',
            ], ';', '"', '');
            $i = 0;
            /** @var Diffusion $d */
            foreach ($this->diffusions->pourExport($f, $criteres) as $d) {
                $o = $d->getOeuvre();
                $l = $d->getLieu();
                $debut = $this->fuseau->local($d->getDebut());
                fputcsv($out, [
                    $d->getId(),
                    $debut->format('Y-m-d'),
                    $debut->format('H:i:s'),
                    $this->fuseau->local($d->getFin())->format('H:i:s'),
                    $d->getDureeSecondes(),
                    $o->getTitre(),
                    $o->getArtiste(),
                    $o->getIsrc(),
                    $o->getOrigine(),
                    $libelles[Referentiel::GENRE_MUSICAL.':'.$o->getGenre()] ?? $o->getGenre(),
                    $libelles[Referentiel::LANGUE.':'.$o->getLangue()] ?? $o->getLangue(),
                    $o->getAyantsDroitTexte(),
                    $l->getNom(),
                    $l->getType(),
                    $l->getVille(),
                    $l->getExploitantNom(),
                    $d->getAppareil()?->getNom() ?? $d->getAppareil()?->getIdentifiant(),
                    $d->getNbDetections(),
                    number_format($d->getScoreConfiance(), 3, ',', ''),
                ], ';', '"', '');
                if (++$i % 500 === 0) {
                    $this->em->clear();
                    flush();
                }
            }
            fclose($out);
        });
        $reponse->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $reponse->headers->set('Content-Disposition', 'attachment; filename="'.$this->nomFichier($f, 'csv').'"');

        return $reponse;
    }

    #[Route('/rapport.pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(Request $r): Response
    {
        $f = FiltreStats::depuisRequete($r, $this->reglages->detectionsMin(), $this->fuseau->tz);
        $topOeuvres = $this->diffusions->parOeuvre($f, 100);
        $ayants = [];
        foreach ($this->em->getRepository(Oeuvre::class)->findBy(['id' => array_column($topOeuvres, 'oeuvreId') ?: [0]]) as $o) {
            $ayants[$o->getId()] = $o->getAyantsDroitTexte();
        }
        $html = $this->renderView('rapport/diffusions.html.twig', [
            'filtre' => $f,
            'lieuFiltre' => $f->lieuId ? $this->em->find(Lieu::class, $f->lieuId) : null,
            'oeuvreFiltre' => $f->oeuvreId ? $this->em->find(Oeuvre::class, $f->oeuvreId) : null,
            'resume' => $this->diffusions->resume($f),
            'detections' => $this->detections->compter($f),
            'oeuvres' => $topOeuvres,
            'ayants' => $ayants,
            'lieux' => $this->diffusions->parLieu($f, 100),
            'genereLe' => new \DateTimeImmutable('now', $this->fuseau->tz),
            'fuseau' => $this->fuseau->nom(),
            'utilisateur' => $this->getUser()?->getUserIdentifier(),
        ]);

        $options = new Options();
        $options->setDefaultFont('DejaVu Sans');
        $options->setIsRemoteEnabled(false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return new Response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->nomFichier($f, 'pdf').'"',
        ]);
    }

    private function nomFichier(FiltreStats $f, string $ext): string
    {
        $du = $f->du?->setTimezone($this->fuseau->tz)->format('Ymd') ?? 'debut';
        $au = $f->au?->modify('-1 second')->setTimezone($this->fuseau->tz)->format('Ymd') ?? (new \DateTimeImmutable('now', $this->fuseau->tz))->format('Ymd');

        return "labrec-diffusions-$du-$au.$ext";
    }
}
