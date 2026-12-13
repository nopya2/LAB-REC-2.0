<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Compteur de numérotation (ex. « avis-2027 » → 12), verrouillé pendant l'attribution : pas de trou ni de doublon. */
#[ORM\Entity]
class SequenceNumero
{
    #[ORM\Id]
    #[ORM\Column(length: 30)]
    private string $cle;

    #[ORM\Column]
    private int $dernier = 0;

    public function __construct(string $cle)
    {
        $this->cle = $cle;
    }

    public function suivant(): int
    {
        return ++$this->dernier;
    }
}
