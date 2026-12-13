<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\AppareilRepository;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Charge le téléphone désigné par un jeton d'appareil (« appareil:<identifiant> »). Un appareil supprimé
 * ou désactivé n'est plus reconnu ; la version du jeton est vérifiée par JwtAppareilListener.
 *
 * @implements UserProviderInterface<AppareilUtilisateur>
 */
final class AppareilUserProvider implements UserProviderInterface
{
    public function __construct(private readonly AppareilRepository $appareils)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        if (!str_starts_with($identifier, AppareilUtilisateur::PREFIXE)) {
            throw new UserNotFoundException();
        }
        $appareil = $this->appareils->findOneBy(['identifiant' => substr($identifier, \strlen(AppareilUtilisateur::PREFIXE))]);
        if ($appareil === null || !$appareil->isActif() || $appareil->getId() === null) {
            throw new UserNotFoundException();
        }

        return new AppareilUtilisateur($appareil->getIdentifiant(), $appareil->getId());
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof AppareilUtilisateur) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return $class === AppareilUtilisateur::class;
    }
}
