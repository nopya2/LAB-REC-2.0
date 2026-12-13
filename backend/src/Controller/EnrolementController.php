<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Appareil;
use App\Entity\Enrolement;
use App\Entity\EvenementAppareil;
use App\Entity\Lieu;
use App\Repository\AppareilRepository;
use App\Security\AppareilUtilisateur;
use App\Security\JwtAppareilListener;
use App\Surveillance\SurveillanceAppareils;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Un jeton par téléphone, sans compte agent partagé :
 *  1. l'administrateur crée un code d'enrôlement à usage unique (nom et lieu facultatifs) ;
 *  2. le téléphone l'échange contre son propre jeton (POST /api/appareils/enroler, sans authentification),
 *     puis le renouvelle avant expiration (POST /api/appareils/jeton) ;
 *  3. l'administrateur peut le révoquer : le jeton est aussitôt refusé et les envois de l'appareil aussi.
 */
final class EnrolementController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AppareilRepository $appareils,
        private readonly JWTTokenManagerInterface $jetons,
        private readonly SurveillanceAppareils $surveillance,
        #[Autowire(env: 'int:JWT_TTL_APPAREIL')] private readonly int $dureeJeton = 2592000,
    ) {
    }

    #[Route('/api/enrolements', name: 'enrolements_liste', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function liste(): JsonResponse
    {
        $maintenant = new \DateTimeImmutable();
        $codes = $this->em->createQueryBuilder()
            ->select('e')->from(Enrolement::class, 'e')
            ->where('e.utiliseLe IS NULL AND e.expireLe > :m')
            ->orWhere('e.utiliseLe > :recent')
            ->setParameter('m', $maintenant)
            ->setParameter('recent', $maintenant->modify('-7 days'))
            ->orderBy('e.createdAt', 'DESC')
            ->setMaxResults(100)
            ->getQuery()->getResult();

        return $this->json(['enrolements' => array_map(fn (Enrolement $e) => $this->resume($e, $maintenant), $codes)]);
    }

    #[Route('/api/enrolements', name: 'enrolements_creer', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function creer(Request $requete): JsonResponse
    {
        $c = json_decode($requete->getContent(), true);
        $c = \is_array($c) ? $c : [];
        $heures = (int) ($c['dureeHeures'] ?? 24);
        if ($heures < 1 || $heures > 720) {
            throw new UnprocessableEntityHttpException('La validité du code doit être comprise entre 1 h et 30 jours.');
        }
        $lieu = null;
        if (!empty($c['lieu'])) {
            $lieu = $this->em->find(Lieu::class, (int) $c['lieu']) ?? throw new UnprocessableEntityHttpException('Lieu introuvable.');
        }
        $maintenant = new \DateTimeImmutable();
        do {
            $code = Enrolement::genererCode();
        } while ($this->em->getRepository(Enrolement::class)->findOneBy(['code' => $code]) !== null);

        $e = new Enrolement($code, isset($c['nom']) ? (string) $c['nom'] : null, $lieu, $maintenant->modify("+$heures hours"), $this->getUser()?->getUserIdentifier() ?? '?');
        $this->em->persist($e);
        $this->em->flush();

        return $this->json($this->resume($e, $maintenant), Response::HTTP_CREATED);
    }

    #[Route('/api/enrolements/{id}', name: 'enrolements_supprimer', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function supprimer(int $id): Response
    {
        $e = $this->em->find(Enrolement::class, $id) ?? throw new NotFoundHttpException('Code introuvable.');
        $this->em->remove($e);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** Ouvert sans authentification : le code à usage unique fait office d'identifiant. */
    #[Route('/api/appareils/enroler', name: 'appareils_enroler', methods: ['POST'])]
    public function enroler(Request $requete): JsonResponse
    {
        $c = json_decode($requete->getContent(), true);
        $c = \is_array($c) ? $c : [];
        $identifiant = trim((string) ($c['appareilId'] ?? ''));
        if ($identifiant === '' || mb_strlen($identifiant) > 64) {
            throw new UnprocessableEntityHttpException('appareilId obligatoire (64 caractères au plus).');
        }
        $maintenant = new \DateTimeImmutable();
        $code = Enrolement::normaliser((string) ($c['code'] ?? ''));
        $enrolement = $code !== null ? $this->em->getRepository(Enrolement::class)->findOneBy(['code' => $code]) : null;
        if (!$enrolement instanceof Enrolement || !$enrolement->estUtilisable($maintenant)) {
            // Même réponse pour un code inconnu, déjà utilisé ou expiré : rien à apprendre en essayant.
            throw new UnprocessableEntityHttpException('Code d\'enrôlement invalide, déjà utilisé ou expiré.');
        }

        $appareil = $this->appareils->findOneBy(['identifiant' => $identifiant]);
        if ($appareil === null) {
            $appareil = new Appareil($identifiant);
            $this->em->persist($appareil);
        }
        $modele = isset($c['modele']) && \is_string($c['modele']) ? mb_substr(trim($c['modele']), 0, 120) : null;
        $appareil->setModele($modele ?: $appareil->getModele());
        if (isset($c['versionAppli']) && \is_string($c['versionAppli'])) {
            $appareil->setVersionAppli(mb_substr(trim($c['versionAppli']), 0, 20));
        }
        $appareil->setNom($enrolement->getNom() ?? $appareil->getNom() ?? $appareil->getModele());
        if ($enrolement->getLieu() !== null) {
            $appareil->setLieu($enrolement->getLieu());
        }
        $version = $appareil->enroler($maintenant);
        $this->em->flush();
        $enrolement->utiliser($appareil, $maintenant);
        $this->surveillance->journaliser($appareil, EvenementAppareil::ENROLE, \sprintf('%s : téléphone enrôlé avec le code %s.', $appareil->libelle(), $enrolement->getCode()), $maintenant);

        return $this->json($this->jeton($appareil, $version) + [
            'appareil' => [
                'id' => $appareil->getId(),
                'nom' => $appareil->libelle(),
                'lieu' => $appareil->getLieu() ? ['id' => $appareil->getLieu()->getId(), 'nom' => $appareil->getLieu()->getNom()] : null,
            ],
        ]);
    }

    /** Renouvellement par le téléphone lui-même, avant l'expiration de son jeton. */
    #[Route('/api/appareils/jeton', name: 'appareils_jeton', methods: ['POST'])]
    #[IsGranted('ROLE_APPAREIL')]
    public function renouveler(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof AppareilUtilisateur) {
            throw new AccessDeniedHttpException('Réservé aux téléphones enrôlés (jeton d\'appareil).');
        }
        $appareil = $this->appareils->find($user->getAppareilId()) ?? throw new AccessDeniedHttpException('Appareil introuvable.');

        return $this->json($this->jeton($appareil, $appareil->getJetonVersion()));
    }

    #[Route('/api/appareils/{id}/revoquer', name: 'appareils_revoquer', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function revoquer(int $id): JsonResponse
    {
        $appareil = $this->appareils->find($id) ?? throw new NotFoundHttpException('Appareil introuvable.');
        $maintenant = new \DateTimeImmutable();
        $appareil->revoquer($maintenant);
        $this->surveillance->journaliser($appareil, EvenementAppareil::REVOQUE, \sprintf('%s : jeton révoqué, envois refusés jusqu\'à un nouvel enrôlement.', $appareil->libelle()), $maintenant);

        return $this->json(['id' => $appareil->getId(), 'actif' => $appareil->isActif(), 'revoqueLe' => $maintenant->format(\DATE_ATOM)]);
    }

    /** @return array{token: string, expire: string} */
    private function jeton(Appareil $appareil, int $version): array
    {
        $user = new AppareilUtilisateur($appareil->getIdentifiant(), (int) $appareil->getId());

        return [
            'token' => $this->jetons->createFromPayload($user, [JwtAppareilListener::CLAIM_VERSION => $version, 'nom' => $appareil->libelle()]),
            'expire' => (new \DateTimeImmutable('+'.$this->dureeJeton.' seconds'))->format(\DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    private function resume(Enrolement $e, \DateTimeImmutable $maintenant): array
    {
        return [
            'id' => $e->getId(),
            'code' => $e->getCode(),
            'nom' => $e->getNom(),
            'lieu' => $e->getLieu() ? ['id' => $e->getLieu()->getId(), 'nom' => $e->getLieu()->getNom()] : null,
            'expireLe' => $e->getExpireLe()->format(\DATE_ATOM),
            'utiliseLe' => $e->getUtiliseLe()?->format(\DATE_ATOM),
            'appareil' => $e->getAppareil() ? ['id' => $e->getAppareil()->getId(), 'nom' => $e->getAppareil()->libelle()] : null,
            'statut' => $e->getUtiliseLe() !== null ? 'utilise' : ($e->getExpireLe() > $maintenant ? 'actif' : 'expire'),
            'creePar' => $e->getCreePar(),
            'createdAt' => $e->getCreatedAt()->format(\DATE_ATOM),
        ];
    }
}
