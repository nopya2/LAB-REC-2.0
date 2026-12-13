<?php

declare(strict_types=1);

namespace App\Fingerprint;

/**
 * Vote sur le décalage temporel.
 *
 * Pour chaque hash commun entre l'extrait et une oeuvre indexée, on calcule
 * Δ = trame_référence − trame_extrait. Si l'extrait provient vraiment de l'oeuvre,
 * un grand nombre de hashes partagent le même Δ (alignement) ; le hasard, lui,
 * disperse les Δ. Le score d'une oeuvre est le nombre de hashes alignés sur le
 * meilleur Δ (Δ−1 et Δ+1 inclus, pour absorber le désalignement des trames).
 */
final class OffsetVoter
{
    /**
     * @param iterable<array{0:int|string,1:int,2:int}> $votes   [idOeuvre, Δ, nombre], agrégés ou non
     * @param int                                       $queryHashCount nombre de hashes de l'extrait
     *
     * @return list<MatchCandidate> triés par score décroissant
     */
    public function rank(iterable $votes, int $queryHashCount, int $limit = 5): array
    {
        /** @var array<int|string,array<int,int>> $hist */
        $hist = [];
        foreach ($votes as [$id, $delta, $count]) {
            $hist[$id][$delta] = ($hist[$id][$delta] ?? 0) + $count;
        }

        $candidates = [];
        foreach ($hist as $id => $deltas) {
            $bestScore = 0;
            $bestDelta = 0;
            foreach ($deltas as $d => $c) {
                $s = $c + ($deltas[$d - 1] ?? 0) + ($deltas[$d + 1] ?? 0);
                if ($s > $bestScore || ($s === $bestScore && $d < $bestDelta)) {
                    $bestScore = $s;
                    $bestDelta = $d;
                }
            }
            $candidates[] = new MatchCandidate(
                $id,
                $bestScore,
                $bestDelta,
                $queryHashCount > 0 ? $bestScore / $queryHashCount : 0.0,
            );
        }

        usort($candidates, static fn (MatchCandidate $a, MatchCandidate $b) => $b->score <=> $a->score ?: $a->deltaFrames <=> $b->deltaFrames);

        return array_slice($candidates, 0, $limit);
    }
}
