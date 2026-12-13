<?php

declare(strict_types=1);

namespace App\Fingerprint;

final class MatchCandidate
{
    public function __construct(
        public readonly int|string $oeuvreId,
        /** Nombre de hashes alignés sur le meilleur décalage. */
        public readonly int $score,
        /** Décalage (en trames) de l'extrait dans l'oeuvre. */
        public readonly int $deltaFrames,
        /** Part des hashes de l'extrait qui sont alignés (0..1). */
        public readonly float $ratio,
    ) {
    }

    public function offsetSeconds(): float
    {
        return FingerprintConfig::frameToSeconds($this->deltaFrames);
    }
}
