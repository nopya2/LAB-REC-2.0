<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Téléphone authentifié par son propre jeton (enrôlement par code), sans compte agent.
 * Il n'a que ROLE_APPAREIL : envoyer ses empreintes et son signal de vie (pour son seul lieu), lire son lieu,
 * la redevance d'un lieu et l'index du catalogue.
 */
final class AppareilUtilisateur implements UserInterface
{
    public const PREFIXE = 'appareil:';

    public function __construct(private readonly string $identifiantAppareil, private readonly int $appareilId)
    {
    }

    public function getIdentifiantAppareil(): string
    {
        return $this->identifiantAppareil;
    }

    public function getAppareilId(): int
    {
        return $this->appareilId;
    }

    public function getUserIdentifier(): string
    {
        return self::PREFIXE.$this->identifiantAppareil;
    }

    public function getRoles(): array
    {
        return ['ROLE_APPAREIL'];
    }

    public function eraseCredentials(): void
    {
    }
}
