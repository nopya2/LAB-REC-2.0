<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Ajoute le profil à la réponse de /api/login et le nom au jeton.
 *
 * L'appli Android se signale par l'en-tête « X-LabRec-Client: android » : son jeton dure JWT_TTL_APPAREIL
 * (30 jours par défaut) pour que l'écoute, le signal de vie et la file hors ligne continuent sans reconnexion.
 * Le backoffice garde la durée par défaut (1 h).
 */
final class JwtLoginListener
{
    public const ENTETE_CLIENT = 'X-LabRec-Client';

    public function __construct(
        private readonly RequestStack $requetes,
        #[Autowire(env: 'int:JWT_TTL_APPAREIL')] private readonly int $dureeAppareil = 2592000,
    ) {
    }

    #[AsEventListener(event: Events::AUTHENTICATION_SUCCESS)]
    public function onSuccess(AuthenticationSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof User) {
            return;
        }
        $data = $event->getData();
        $data['user'] = ['id' => $user->getId(), 'email' => $user->getEmail(), 'nom' => $user->getNom(), 'roles' => $user->getRoles()];
        $event->setData($data);
    }

    #[AsEventListener(event: Events::JWT_CREATED)]
    public function onCreated(JWTCreatedEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User) {
            $payload = $event->getData();
            $payload['nom'] = $user->getNom();
            if ($this->requetes->getMainRequest()?->headers->get(self::ENTETE_CLIENT) === 'android') {
                $payload['exp'] = time() + $this->dureeAppareil;
            }
            $event->setData($payload);
        }
    }
}
