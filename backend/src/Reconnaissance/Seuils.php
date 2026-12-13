<?php

declare(strict_types=1);

namespace App\Reconnaissance;

/** Seuils de décision (réglables dans le backoffice). */
final class Seuils
{
    public function __construct(
        /** Nombre minimal de hashes alignés sur le même décalage. */
        public readonly int $scoreMin = 15,
        /** Le meilleur score doit valoir au moins margeMin × le score de la 2e oeuvre. */
        public readonly float $margeMin = 2.0,
    ) {
    }
}
