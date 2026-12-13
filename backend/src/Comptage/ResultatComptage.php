<?php

declare(strict_types=1);

namespace App\Comptage;

use App\Entity\Diffusion;

final class ResultatComptage
{
    public function __construct(
        public readonly Diffusion $diffusion,
        /** true si la détection a ouvert une nouvelle diffusion. */
        public readonly bool $nouvelle,
        /** Nombre de diffusions existantes fusionnées dans celle-ci (détection arrivée en retard). */
        public readonly int $fusionnees = 0,
    ) {
    }
}
