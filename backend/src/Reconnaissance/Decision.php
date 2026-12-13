<?php

declare(strict_types=1);

namespace App\Reconnaissance;

use App\Fingerprint\MatchCandidate;

final class Decision
{
    /** @param list<MatchCandidate> $candidats */
    public function __construct(
        public readonly ?MatchCandidate $retenu,
        public readonly float $confiance,
        public readonly int $score,
        public readonly int $scoreSecond,
        public readonly array $candidats,
        public readonly string $motif,
    ) {
    }

    public function estReconnu(): bool
    {
        return $this->retenu !== null;
    }
}
