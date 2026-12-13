<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        // Les horodatages sont stockés sans fuseau (colonnes « timestamp ») et comparés entre eux
        // pour le comptage : toute l'application travaille en UTC, quel que soit le php.ini.
        // L'affichage (filtres, statistiques, exports) se fait dans le fuseau APP_FUSEAU : voir Statistiques\Fuseau.
        date_default_timezone_set('UTC');
        parent::boot();
    }
}
