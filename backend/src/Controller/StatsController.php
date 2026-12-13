<?php

declare(strict_types=1);

namespace App\Controller;

use App\Couverture\CalculCouverture;
use App\Entity\Referentiel;
use App\Reglages\Reglages;
use App\Repository\DetectionRepository;
use App\Repository\DiffusionRepository;
use App\Repository\ReferentielRepository;
use App\Statistiques\CarteLieux;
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
        private readonly CalculCouverture $couverture,
        private readonly CarteLieux $carte,
        private readonly ReferentielRepository $referentiels,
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

    /** Heures de pointe (jour de la semaine × heure locale), mêmes filtres que les autres statistiques. */
    #[Route('/heures', name: 'heures', methods: ['GET'])]
    public function heures(Request $r): JsonResponse
    {
        return $this->json($this->diffusions->parJourEtHeure($this->filtre($r)));
    }

    /**
     * Répertoire diffusé : part du national et de l'étranger, genres et langues (diffusions comptées).
     * Les œuvres non renseignées apparaissent avec un code null.
     */
    #[Route('/repertoire', name: 'repertoire', methods: ['GET'])]
    public function repertoire(Request $r): JsonResponse
    {
        $f = $this->filtre($r);
        $libelles = function (string $type, array $lignes): array {
            $noms = [];
            foreach ($this->referentiels->findBy(['type' => $type]) as $ref) {
                $noms[$ref->getCode()] = $ref->getLibelle();
            }

            return array_map(static fn (array $l) => ['code' => $l['cle'], 'libelle' => $l['cle'] === null ? null : ($noms[$l['cle']] ?? $l['cle']), 'diffusions' => $l['diffusions']], $lignes);
        };

        return $this->json([
            'origines' => array_map(static fn (array $l) => ['origine' => $l['cle'], 'diffusions' => $l['diffusions']], $this->diffusions->parCaracteristiqueOeuvre($f, 'origine')),
            'genres' => $libelles(Referentiel::GENRE_MUSICAL, $this->diffusions->parCaracteristiqueOeuvre($f, 'genre')),
            'langues' => $libelles(Referentiel::LANGUE, $this->diffusions->parCaracteristiqueOeuvre($f, 'langue')),
        ]);
    }

    #[Route('/periode', name: 'periode', methods: ['GET'])]
    public function periode(Request $r): JsonResponse
    {
        return $this->json($this->diffusions->parPeriode($this->filtre($r), $r->query->getString('granularite', 'jour')));
    }

    /**
     * Couverture d'écoute : minutes écoutées pendant les heures d'ouverture de chaque lieu, sur la période
     * (par défaut les 7 derniers jours). Avec « lieu », détail jour par jour.
     */
    #[Route('/couverture', name: 'couverture', methods: ['GET'])]
    public function couverture(Request $r): JsonResponse
    {
        $f = $this->filtre($r);
        // Par défaut jusqu'à la fin d'aujourd'hui (heure du pays).
        $fin = $f->au ?? (new \DateTimeImmutable('tomorrow', $this->fuseau->tz))->setTimezone(new \DateTimeZone('UTC'));
        $debut = $f->du ?? $fin->modify('-7 days');
        if ($fin <= $debut || $fin->getTimestamp() - $debut->getTimestamp() > 92 * 86400) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Période de couverture : 92 jours au plus, « du » avant « au ».');
        }

        return $this->json([
            'du' => $debut->setTimezone($this->fuseau->tz)->format('Y-m-d'),
            'au' => $fin->modify('-1 second')->setTimezone($this->fuseau->tz)->format('Y-m-d'),
            'lieux' => $this->couverture->calculer($debut, $fin, $this->fuseau->tz, $f->lieuId),
        ]);
    }

    /**
     * Carte du tableau de bord : par lieu actif, diffusions et couverture de la période (du..au, par défaut
     * les 30 derniers jours), impayés à ce jour et état des téléphones. Les lieux sans coordonnées sont inclus
     * (latitude null) pour que le backoffice puisse les signaler.
     */
    #[Route('/carte', name: 'carte', methods: ['GET'])]
    public function carte(Request $r): JsonResponse
    {
        $f = $this->filtre($r);
        $fin = $f->au ?? (new \DateTimeImmutable('tomorrow', $this->fuseau->tz))->setTimezone(new \DateTimeZone('UTC'));
        $debut = $f->du ?? $fin->modify('-30 days');
        if ($fin <= $debut) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Période invalide : « du » doit précéder « au ».');
        }

        // Tous les lieux restent sur la carte : le filtre « lieu » du tableau de bord sert seulement à le mettre en évidence.
        $tous = new FiltreStats($f->du, $f->au, null, $f->oeuvreId, $f->detectionsMin, $f->fuseau);

        // Les avis sont émis en francs CFA (XAF), seule devise des barèmes au Gabon.
        return $this->json(['devise' => 'XAF'] + $this->carte->calculer($tous, $debut, $fin, $this->fuseau->tz));
    }

    private function filtre(Request $r): FiltreStats
    {
        return FiltreStats::depuisRequete($r, $this->reglages->detectionsMin(), $this->fuseau->tz);
    }
}
