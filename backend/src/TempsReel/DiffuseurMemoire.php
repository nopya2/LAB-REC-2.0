<?php

declare(strict_types=1);

namespace App\TempsReel;

/** Diffuseur des tests : garde les publications en mémoire pour les vérifier. */
final class DiffuseurMemoire implements Diffuseur
{
    /** @var list<array{sujet: string, donnees: array<string, mixed>}> */
    public array $publications = [];

    public function publier(string $sujet, array $donnees): void
    {
        $this->publications[] = ['sujet' => $sujet, 'donnees' => $donnees];
    }
}
