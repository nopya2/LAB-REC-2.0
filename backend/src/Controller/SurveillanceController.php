<?php

declare(strict_types=1);

namespace App\Controller;

use App\Reglages\Reglages;
use App\Surveillance\SignalAppareil;
use App\Surveillance\SurveillanceAppareils;
use App\TempsReel\Diffuseur;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\Grant;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Signal de vie des téléphones et abonnement du backoffice aux alertes temps réel. */
final class SurveillanceController extends AbstractController
{
    use LectureRequete;

    private const DUREE_ABONNEMENT = 12 * 3600;

    public function __construct(
        private readonly SurveillanceAppareils $surveillance,
        private readonly Reglages $reglages,
        private readonly HubInterface $hub,
        #[Autowire(env: 'MERCURE_JWT_ISSUER')] private readonly string $emetteur = 'labrec',
    ) {
    }

    /**
     * Corps : {appareilId, ecouteActive, lieuId?, batteriePct?, enCharge?, fileAttente?, niveauDb?, alerte?,
     * latitude?, longitude?, modele?, versionAppli?, temperatureC?, reseau?, niveauMoyenDb?}. L'heure retenue est celle
     * du serveur.
     */
    #[Route('/api/appareils/signal', name: 'appareil_signal', methods: ['POST'])]
    #[IsGranted('ROLE_APPAREIL')]
    public function signal(Request $r): JsonResponse
    {
        try {
            $s = SignalAppareil::depuis($this->corps($r));
        } catch (\InvalidArgumentException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
        $a = $this->surveillance->signal($s, new \DateTimeImmutable());

        return $this->json([
            'appareil' => ['id' => $a->getId(), 'nom' => $a->libelle(), 'etat' => $a->getEtat()],
            // Lieu affecté par le serveur : un téléphone enrôlé s'y range (déplacement décidé par l'administrateur).
            'lieu' => $a->getLieu() ? ['id' => $a->getLieu()->getId(), 'nom' => $a->getLieu()->getNom()] : null,
            // Le téléphone cale sa cadence sur ce délai (il envoie bien plus souvent que nécessaire).
            'delaiInactiviteMinutes' => $this->reglages->delaiInactiviteMinutes(),
        ]);
    }

    /**
     * Ouvre l'abonnement du backoffice : pose le cookie « mercureAuthorization » (jeton d'abonné, limité au chemin
     * du hub, relayé par Nginx sur la même origine) et renvoie l'adresse du hub et les sujets à écouter.
     */
    #[Route('/api/temps-reel/abonnement', name: 'temps_reel_abonnement', methods: ['POST'])]
    #[IsGranted('ROLE_AGENT')]
    public function abonnement(Request $r): JsonResponse
    {
        $sujets = [Diffuseur::SUJET_APPAREILS];
        $fabrique = $this->hub->getFactory();
        if ($fabrique === null) {
            return $this->json(['actif' => false]);
        }
        $expire = new \DateTimeImmutable('+'.self::DUREE_ABONNEMENT.' seconds');
        $jeton = $fabrique->create([new Grant([Grant::ACTION_SUBSCRIBE], $sujets)], ['iss' => $this->emetteur, 'exp' => $expire]);
        $chemin = parse_url($this->hub->getPublicUrl(), \PHP_URL_PATH) ?: '/.well-known/mercure';

        $reponse = $this->json(['actif' => true, 'hub' => $chemin, 'sujets' => $sujets, 'expire' => $expire->format(\DATE_ATOM)]);
        $reponse->headers->setCookie(
            Cookie::create('mercureAuthorization', $jeton, $expire, $chemin, null, $r->isSecure(), true, false, Cookie::SAMESITE_STRICT),
        );

        return $reponse;
    }
}
