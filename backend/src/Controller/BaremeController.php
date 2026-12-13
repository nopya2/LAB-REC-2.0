<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AvisRedevance;
use App\Entity\Bareme;
use App\Entity\BaremeVersion;
use App\Entity\CoefficientBareme;
use App\Entity\Lieu;
use App\Entity\Referentiel;
use App\Entity\TrancheBareme;
use App\Redevance\Argent;
use App\Redevance\Periode;
use App\Redevance\RegleMetierException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Création des barèmes et de leurs versions (admin). Une version n'est jamais modifiée : changer un tarif,
 * c'est créer une nouvelle version, qui commence au début d'une période et clôt la précédente la veille.
 */
final class BaremeController extends AbstractController
{
    use LectureRequete;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /** Listes de valeurs pour les formulaires (types d'établissement, modes, critères, conditions…). */
    #[Route('/api/redevances/references', name: 'redevances_references', methods: ['GET'])]
    #[IsGranted('ROLE_AGENT')]
    public function references(): JsonResponse
    {
        return $this->json([
            'typesEtablissement' => Lieu::TYPES,
            // Catégories actives du référentiel : [{code, libelle}].
            'categories' => $this->em->getRepository(Referentiel::class)->actifs(Referentiel::CATEGORIE_LIEU),
            'modesCalcul' => BaremeVersion::MODES,
            'periodicites' => Periode::PERIODICITES,
            'criteres' => TrancheBareme::CRITERES,
            'conditions' => CoefficientBareme::CONDITIONS,
            'sens' => CoefficientBareme::SENS,
        ]);
    }

    /** Corps : {code, nom, description?, version: {…}} (voir nouvelleVersion pour la version). */
    #[Route('/api/baremes', name: 'bareme_creer', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function creer(Request $r): JsonResponse
    {
        $c = $this->corps($r);
        $b = (new Bareme())
            ->setCode((string) ($c['code'] ?? ''))
            ->setNom((string) ($c['nom'] ?? ''))
            ->setDescription(isset($c['description']) && $c['description'] !== '' ? (string) $c['description'] : null);
        $erreurs = $this->validator->validate($b);
        if (\count($erreurs) > 0) {
            throw new RegleMetierException($erreurs[0]->getMessage());
        }
        if (!\is_array($c['version'] ?? null)) {
            throw new RegleMetierException('La première version du barème est obligatoire.');
        }
        $this->em->persist($b);
        $this->construireVersion($b, $c['version']);
        $this->em->flush();

        return $this->json($b, 201, [], ['groups' => ['bareme:read']]);
    }

    /**
     * Corps : {validDu, typesEtablissement[], modeCalcul, periodicite, devise?, montantForfait?, montantParDiffusion?,
     * forfaitMinimum?, seuilDiffusions?, commentaire?, tranches[{critere, borneMin?, borneMax?, valeur?, montant?, coefficient?}],
     * coefficients[{libelle, sens, tauxPct, condition, seuil?}]}. Montants en unités de la devise.
     */
    #[Route('/api/baremes/{id}/versions', name: 'bareme_version_creer', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function nouvelleVersion(Bareme $bareme, Request $r): JsonResponse
    {
        $this->construireVersion($bareme, $this->corps($r));
        $this->em->flush();
        $this->em->refresh($bareme); // versions dans l'ordre (la plus récente d'abord)

        return $this->json($bareme, 201, [], ['groups' => ['bareme:read']]);
    }

    /** @param array<string, mixed> $c */
    private function construireVersion(Bareme $b, array $c): BaremeVersion
    {
        $periodicite = (string) ($c['periodicite'] ?? Periode::MENSUELLE);
        if (!\in_array($periodicite, Periode::PERIODICITES, true)) {
            throw new RegleMetierException('Périodicité inconnue (mensuelle, trimestrielle ou annuelle).');
        }
        $mode = (string) ($c['modeCalcul'] ?? '');
        if (!\in_array($mode, BaremeVersion::MODES, true)) {
            throw new RegleMetierException('Mode de calcul inconnu (forfait, criteres, diffusion ou mixte).');
        }
        $validDu = $this->jourObligatoire($c['validDu'] ?? null, 'Début de validité');
        if (!Periode::estDebutDePeriode($periodicite, $validDu)) {
            throw new RegleMetierException(\sprintf('Une version %s doit commencer le premier jour d\'une période (ex. %s).', $periodicite, Periode::contenant($periodicite, $validDu)->suivante()->debut->format('d/m/Y')));
        }

        $precedente = $b->derniereVersion();
        if ($precedente !== null) {
            if ($validDu <= $precedente->getValidDu()) {
                throw new RegleMetierException(\sprintf('La nouvelle version doit commencer après la v%d (%s).', $precedente->getNumero(), $precedente->getValidDu()->format('d/m/Y')));
            }
            if (!Periode::estDebutDePeriode($precedente->getPeriodicite(), $validDu)) {
                throw new RegleMetierException('La nouvelle version doit commencer au début d\'une période de la version précédente, pour la clore proprement.');
            }
            $dejaFacture = (int) $this->em->createQuery(
                'SELECT COUNT(a.id) FROM App\Entity\AvisRedevance a JOIN a.baremeVersion v
                 WHERE v.bareme = :b AND a.periodeFin >= :du AND a.statut <> :annule'
            )->setParameters(['b' => $b, 'du' => $validDu->format('Y-m-d'), 'annule' => AvisRedevance::ANNULE])->getSingleScalarResult();
            if ($dejaFacture > 0) {
                throw new RegleMetierException(\sprintf('%d avis existent déjà pour des périodes à partir du %s : choisissez une date ultérieure.', $dejaFacture, $validDu->format('d/m/Y')));
            }
        }

        $types = array_values(array_filter((array) ($c['typesEtablissement'] ?? []), 'is_string'));
        if ($types === []) {
            throw new RegleMetierException('Choisissez au moins un type d\'établissement.');
        }
        foreach ($types as $t) {
            if (!\in_array($t, Lieu::TYPES, true)) {
                throw new RegleMetierException("Type d'établissement inconnu : $t.");
            }
        }
        $this->verifierChevauchement($b, $types, $validDu);

        $v = (new BaremeVersion($b, ($precedente?->getNumero() ?? 0) + 1, $validDu))
            ->setTypesEtablissement($types)
            ->setModeCalcul($mode)
            ->setPeriodicite($periodicite)
            ->setDevise((string) ($c['devise'] ?? 'XAF'))
            ->setCommentaire(isset($c['commentaire']) && $c['commentaire'] !== '' ? (string) $c['commentaire'] : null)
            ->setCreePar($this->utilisateur());
        if (!preg_match('/^[A-Z]{3}$/', $v->getDevise())) {
            throw new RegleMetierException('Devise : code ISO à 3 lettres (ex. XAF).');
        }

        $forfait = $this->montant($c['montantForfait'] ?? null, 'Montant forfaitaire');
        $parDiffusion = $this->montant($c['montantParDiffusion'] ?? null, 'Montant par diffusion');
        $minimum = $this->montant($c['forfaitMinimum'] ?? null, 'Forfait minimum');
        $seuil = isset($c['seuilDiffusions']) && $c['seuilDiffusions'] !== '' ? (int) $c['seuilDiffusions'] : null;
        match ($mode) {
            BaremeVersion::FORFAIT => $forfait ?? throw new RegleMetierException('Montant forfaitaire obligatoire.'),
            BaremeVersion::DIFFUSION => $parDiffusion ?? throw new RegleMetierException('Montant par diffusion obligatoire.'),
            BaremeVersion::MIXTE => ($minimum !== null && $parDiffusion !== null) ?: throw new RegleMetierException('Forfait minimum et montant par diffusion obligatoires.'),
            default => null,
        };
        if ($seuil !== null && $seuil < 0) {
            throw new RegleMetierException('Le seuil de diffusions ne peut pas être négatif.');
        }
        $v->definirMontants(
            $mode === BaremeVersion::FORFAIT ? $forfait : null,
            \in_array($mode, [BaremeVersion::DIFFUSION, BaremeVersion::MIXTE], true) ? $parDiffusion : null,
            $mode === BaremeVersion::MIXTE ? $minimum : null,
            $mode === BaremeVersion::MIXTE ? ($seuil ?? 0) : null,
        );

        if ($mode === BaremeVersion::CRITERES) {
            foreach ((array) ($c['tranches'] ?? []) as $i => $t) {
                $v->ajouterTranche($this->tranche($v, (array) $t, $i + 1));
            }
            if ($v->getTranches()->isEmpty()) {
                throw new RegleMetierException('Un barème selon des critères doit avoir au moins une tranche.');
            }
        }
        foreach ((array) ($c['coefficients'] ?? []) as $i => $k) {
            $v->ajouterCoefficient($this->coefficient($v, (array) $k, $i + 1));
        }

        $precedente?->cloreLe($validDu->modify('-1 day'));
        $b->ajouterVersion($v);
        $this->em->persist($v);

        return $v;
    }

    /** @param list<string> $types */
    private function verifierChevauchement(Bareme $b, array $types, \DateTimeImmutable $du): void
    {
        /** @var list<BaremeVersion> $autres */
        $autres = $this->em->createQueryBuilder()
            ->select('v', 'ab')->from(BaremeVersion::class, 'v')->join('v.bareme', 'ab')
            ->where('ab.actif = true')
            ->andWhere('ab <> :b')
            ->andWhere('v.validAu IS NULL OR v.validAu >= :du')
            ->setParameter('b', $b->getId() ?? 0)
            ->setParameter('du', $du->format('Y-m-d'))
            ->getQuery()->getResult();
        foreach ($autres as $autre) {
            $communs = array_intersect($types, $autre->getTypesEtablissement());
            if ($communs !== []) {
                throw new RegleMetierException(\sprintf('Type(s) %s déjà couvert(s) par le barème « %s » à cette date : un type d\'établissement ne relève que d\'un barème actif.', implode(', ', $communs), $autre->getBareme()->getNom()));
            }
        }
    }

    /** @param array<string, mixed> $t */
    private function tranche(BaremeVersion $v, array $t, int $n): TrancheBareme
    {
        $critere = (string) ($t['critere'] ?? '');
        if (!\in_array($critere, TrancheBareme::CRITERES, true)) {
            throw new RegleMetierException("Tranche $n : critère inconnu.");
        }
        $tranche = new TrancheBareme($v, $critere);
        $min = isset($t['borneMin']) && $t['borneMin'] !== '' ? (float) $t['borneMin'] : null;
        $max = isset($t['borneMax']) && $t['borneMax'] !== '' ? (float) $t['borneMax'] : null;
        $valeur = isset($t['valeur']) ? trim((string) $t['valeur']) : null;
        $montant = $this->montant($t['montant'] ?? null, "Tranche $n : montant");
        $coef = isset($t['coefficient']) && $t['coefficient'] !== '' ? (float) $t['coefficient'] : null;
        if ($tranche->estNumerique()) {
            if ($min === null && $max === null) {
                throw new RegleMetierException("Tranche $n : indiquez une borne minimale et/ou maximale.");
            }
            if ($min !== null && $max !== null && $max < $min) {
                throw new RegleMetierException("Tranche $n : la borne maximale est inférieure à la borne minimale.");
            }
            $valeur = null;
        } else {
            if ($valeur === null || $valeur === '') {
                throw new RegleMetierException("Tranche $n : indiquez la valeur (zone ou catégorie).");
            }
            $min = $max = null;
        }
        if ($montant === null && $coef === null) {
            throw new RegleMetierException("Tranche $n : indiquez un montant et/ou un coefficient.");
        }
        if ($coef !== null && $coef <= 0) {
            throw new RegleMetierException("Tranche $n : le coefficient doit être positif.");
        }

        return $tranche->definir($min, $max, $valeur, $montant, $coef);
    }

    /** @param array<string, mixed> $k */
    private function coefficient(BaremeVersion $v, array $k, int $n): CoefficientBareme
    {
        $libelle = trim((string) ($k['libelle'] ?? ''));
        $sens = (string) ($k['sens'] ?? '');
        $condition = (string) ($k['condition'] ?? '');
        $taux = (float) ($k['tauxPct'] ?? 0);
        $seuil = isset($k['seuil']) && $k['seuil'] !== '' ? (float) $k['seuil'] : null;
        if (!\in_array($sens, CoefficientBareme::SENS, true)) {
            throw new RegleMetierException("Coefficient $n : sens inconnu (majoration ou reduction).");
        }
        if (!\array_key_exists($condition, CoefficientBareme::CONDITIONS)) {
            throw new RegleMetierException("Coefficient $n : condition inconnue.");
        }
        if ($taux <= 0 || $taux > 100) {
            throw new RegleMetierException("Coefficient $n : le taux doit être compris entre 0 et 100 %.");
        }
        if ($condition === 'surface_max' && ($seuil === null || $seuil <= 0)) {
            throw new RegleMetierException("Coefficient $n : indiquez la surface maximale (m²).");
        }

        return new CoefficientBareme($v, $libelle !== '' ? $libelle : CoefficientBareme::CONDITIONS[$condition], $sens, $taux, $condition, $seuil);
    }

    private function montant(mixed $v, string $champ): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (!is_numeric($v) || (float) $v < 0) {
            throw new RegleMetierException("$champ : nombre positif attendu.");
        }

        return Argent::versCentimes($v);
    }
}
