<?php

declare(strict_types=1);

namespace App\Message;

/** Génère les avis des périodes closes à la fin du mois indiqué (« 2026-11 » ; null = le mois précédent). */
final class GenererAvisPeriode
{
    public function __construct(public readonly ?string $mois = null)
    {
    }
}
