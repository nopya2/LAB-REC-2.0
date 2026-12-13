<?php

declare(strict_types=1);

namespace App\Controller;

use App\Reglages\Reglages;
use App\Repository\DetectionRepository;
use App\Repository\DiffusionRepository;
use App\Statistiques\FiltreStats;
use App\Statistiques\Fuseau;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Statistiques du tableau de bord. Filtres communs : du, au (AAAA-MM-JJ), lieu, oeuvre.
 * Seules les diffusions confirmées (≥ comptage.detections_min détections) sont comptées.
 */
#[IsGranted('ROLE_AGENT')]
#[Route('/api/stats', name: 'stats_')]
final class StatsController extends AbstractController
{
    public function __construct(
        private readonly DiffusionRepository $diffusions,
        private readonly DetectionRepository $detections,
        private readonly Reglages $reglages,
        private readonly Fuseau $fuseau,
    ) {
    }

    #[Route('/resume', name: 'resume', methods: ['GET'])]
    public function resume(Request $r): JsonResponse
    {
        $f = $this->filtre($r);

        return $this->json($this->diffusions->resume($f) + ['detections' => $this->detections->compter($f)]);
    }

    #[Route('/oeuvres', name: 'oeuvres', methods: ['GET'])]
    public function oeuvres(Request $r): JsonResponse
    {
        return $this->json($this->diffusions->parOeuvre($this->filtre($r), min(200, max(1, $r->query->getInt('limite', 10)))));
    }

    #[Route('/lieux', name: 'lieux', methods: ['GET'])]
    public function lieux(Request $r): JsonResponse
    {
        return $this->json($this->diffusions->parLieu($this->filtre($r)));
    }

    #[Route('/periode', name: 'periode', methods: ['GET'])]
    public function periode(Request $r): JsonResponse
    {
        return $this->json($this->diffusions->parPeriode($this->filtre($r), $r->query->getString('granularite', 'jour')));
    }

    private function filtre(Request $r): FiltreStats
    {
        return FiltreStats::depuisRequete($r, $this->reglages->detectionsMin(), $this->fuseau->tz);
    }
}
