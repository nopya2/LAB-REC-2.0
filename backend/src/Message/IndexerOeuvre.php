<?php

declare(strict_types=1);

namespace App\Message;

/** Demande asynchrone de calcul des empreintes d'une oeuvre (transport « async »). */
final class IndexerOeuvre
{
    public function __construct(public readonly int $oeuvreId)
    {
    }
}
