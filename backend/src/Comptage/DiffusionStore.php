<?php

declare(strict_types=1);

namespace App\Comptage;

use App\Entity\Diffusion;
use App\Entity\Lieu;
use App\Entity\Oeuvre;

/** Accès aux diffusions nécessaire au comptage (Doctrine en prod, mémoire en test). */
interface DiffusionStore
{
    /**
     * Sérialise le comptage pour un couple (lieu, oeuvre) jusqu'à la fin de la transaction,
     * pour que deux téléphones du même lieu ne créent pas deux diffusions en parallèle.
     */
    public function verrouiller(Lieu $lieu, Oeuvre $oeuvre): void;

    /**
     * Diffusions de cette oeuvre dans ce lieu qui touchent l'intervalle [de, a]
     * (fin ≥ de et debut ≤ a), triées par début.
     *
     * @return list<Diffusion>
     */
    public function voisines(Lieu $lieu, Oeuvre $oeuvre, \DateTimeImmutable $de, \DateTimeImmutable $a): array;

    public function ajouter(Diffusion $diffusion): void;

    /** Supprime $absorbee après avoir rattaché ses détections à $cible. */
    public function fusionner(Diffusion $absorbee, Diffusion $cible): void;
}
