<?php

declare(strict_types=1);

namespace App\Tests\Comptage;

use App\Comptage\DiffusionStore;
use App\Entity\Diffusion;
use App\Entity\Lieu;
use App\Entity\Oeuvre;

final class InMemoryDiffusionStore implements DiffusionStore
{
    /** @var list<Diffusion> */
    public array $diffusions = [];

    public function verrouiller(Lieu $lieu, Oeuvre $oeuvre): void
    {
    }

    public function voisines(Lieu $lieu, Oeuvre $oeuvre, \DateTimeImmutable $de, \DateTimeImmutable $a): array
    {
        $r = array_values(array_filter(
            $this->diffusions,
            static fn (Diffusion $d) => $d->getLieu() === $lieu && $d->getOeuvre() === $oeuvre && $d->getFin() >= $de && $d->getDebut() <= $a,
        ));
        usort($r, static fn (Diffusion $x, Diffusion $y) => $x->getDebut() <=> $y->getDebut());

        return $r;
    }

    public function ajouter(Diffusion $diffusion): void
    {
        $this->diffusions[] = $diffusion;
    }

    public function fusionner(Diffusion $absorbee, Diffusion $cible): void
    {
        $this->diffusions = array_values(array_filter($this->diffusions, static fn (Diffusion $d) => $d !== $absorbee));
    }

    /** @return list<Diffusion> */
    public function de(Oeuvre $o, ?Lieu $l = null): array
    {
        return array_values(array_filter($this->diffusions, static fn (Diffusion $d) => $d->getOeuvre() === $o && ($l === null || $d->getLieu() === $l)));
    }
}
