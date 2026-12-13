<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\AppareilRepository;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Jetons propres aux téléphones : longue durée (JWT_TTL_APPAREIL, renouvelés par le téléphone)
 * et révocables. Le jeton porte la version de l'appareil (« jv ») ; un enrôlement ou une révocation
 * l'incrémente côté serveur, ce qui invalide aussitôt les jetons précédents.
 */
final class JwtAppareilListener
{
    public const CLAIM_VERSION = 'jv';

    public function __construct(
        private readonly AppareilRepository $appareils,
        #[Autowire(env: 'int:JWT_TTL_APPAREIL')] private readonly int $duree = 2592000,
    ) {
    }

    #[AsEventListener(event: Events::JWT_CREATED)]
    public function onCreated(JWTCreatedEvent $event): void
    {
        if ($event->getUser() instanceof AppareilUtilisateur) {
            $payload = $event->getData();
            $payload['exp'] = time() + $this->duree;
            $event->setData($payload);
        }
    }

    #[AsEventListener(event: Events::JWT_DECODED)]
    public function onDecoded(JWTDecodedEvent $event): void
    {
        $payload = $event->getPayload();
        $nom = (string) ($payload['username'] ?? '');
        if (!str_starts_with($nom, AppareilUtilisateur::PREFIXE)) {
            return;
        }
        $appareil = $this->appareils->findOneBy(['identifiant' => substr($nom, \strlen(AppareilUtilisateur::PREFIXE))]);
        if ($appareil === null || !$appareil->isActif() || (int) ($payload[self::CLAIM_VERSION] ?? -1) !== $appareil->getJetonVersion()) {
            $event->markAsInvalid();
        }
    }
}
