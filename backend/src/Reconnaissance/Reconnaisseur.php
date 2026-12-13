<?php

declare(strict_types=1);

namespace App\Reconnaissance;

use App\Fingerprint\OffsetVoter;
use App\Repository\EmpreinteRepository;

/** Reconnaissance d'un extrait à partir de ses hashes : vote SQL + décision. */
final class Reconnaisseur
{
    private readonly OffsetVoter $voter;
    private readonly MatchDecider $decider;

    public function __construct(private readonly EmpreinteRepository $empreintes)
    {
        $this->voter = new OffsetVoter();
        $this->decider = new MatchDecider();
    }

    /**
     * @param list<int> $hashes
     * @param list<int> $offsets
     */
    public function reconnaitre(array $hashes, array $offsets, Seuils $seuils): Decision
    {
        $votes = $this->empreintes->votes($hashes, $offsets);
        $candidats = $this->voter->rank($votes, count($hashes), 5);

        return $this->decider->decider($candidats, $seuils);
    }
}
