<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationSuccessEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/** Ajoute le profil à la réponse de /api/login et le nom au jeton. */
final class JwtLoginListener
{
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
            $event->setData($payload);
        }
    }
}
