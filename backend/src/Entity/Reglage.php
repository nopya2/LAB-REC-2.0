<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Paramètre réglable depuis le backoffice (seuils de reconnaissance, comptage). */
#[ORM\Entity]
class Reglage
{
    #[ORM\Id]
    #[ORM\Column(length: 60)]
    private string $cle;

    #[ORM\Column(length: 255)]
    private string $valeur;

    #[ORM\Column]
    private \DateTimeImmutable $modifieLe;

    public function __construct(string $cle, string $valeur)
    {
        $this->cle = $cle;
        $this->valeur = $valeur;
        $this->modifieLe = new \DateTimeImmutable();
    }

    public function getCle(): string
    {
        return $this->cle;
    }

    public function getValeur(): string
    {
        return $this->valeur;
    }

    public function setValeur(string $valeur): void
    {
        $this->valeur = $valeur;
        $this->modifieLe = new \DateTimeImmutable();
    }

    public function getModifieLe(): \DateTimeImmutable
    {
        return $this->modifieLe;
    }
}
