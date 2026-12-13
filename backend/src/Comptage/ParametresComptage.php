<?php

declare(strict_types=1);

namespace App\Comptage;

final class ParametresComptage
{
    public function __construct(
        /** Silence maximal (s) entre deux détections d'une même diffusion. */
        public readonly int $ecartMaxSecondes = 45,
        /**
         * Marge (s) au-delà de la durée de l'oeuvre : une « diffusion » plus longue que
         * durée + marge, c'est que le titre a été rejoué → nouvelle diffusion.
         */
        public readonly int $toleranceDureeSecondes = 30,
    ) {
    }
}
