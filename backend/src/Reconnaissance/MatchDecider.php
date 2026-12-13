<?php

declare(strict_types=1);

namespace App\Reconnaissance;

use App\Fingerprint\MatchCandidate;

/**
 * Décide si le meilleur candidat du vote est une vraie reconnaissance.
 *
 * Deux conditions (calibrées sur le banc d'essai, voir docs/fingerprint-spec.md) :
 *  - score absolu ≥ scoreMin : assez de hashes alignés ;
 *  - score ≥ margeMin × score du 2e : le titre se détache nettement des autres.
 *    Un extrait non indexé produit des scores faibles ET groupés ; un vrai extrait,
 *    un pic isolé.
 *
 * Confiance (0..1) = force × netteté, avec
 *  force   = 1 − exp(−score / scoreMin)   (0,63 au seuil, 0,95 à 3× le seuil)
 *  netteté = 1 − score2 / score           (0 si ex aequo, 1 si aucun concurrent)
 */
final class MatchDecider
{
    /** @param list<MatchCandidate> $candidats triés par score décroissant */
    public function decider(array $candidats, Seuils $seuils): Decision
    {
        $top = $candidats[0] ?? null;
        if ($top === null) {
            return new Decision(null, 0.0, 0, 0, [], 'aucun hash commun');
        }
        $second = isset($candidats[1]) ? $candidats[1]->score : 0;
        $force = 1 - exp(-$top->score / max(1, $seuils->scoreMin));
        $nettete = $top->score > 0 ? 1 - $second / $top->score : 0.0;
        $confiance = round(max(0.0, $force * $nettete), 3);

        if ($top->score < $seuils->scoreMin) {
            return new Decision(null, $confiance, $top->score, $second, $candidats, sprintf('score %d < %d', $top->score, $seuils->scoreMin));
        }
        if ($top->score < $seuils->margeMin * $second) {
            return new Decision(null, $confiance, $top->score, $second, $candidats, sprintf('ambigu : %d contre %d', $top->score, $second));
        }

        return new Decision($top, $confiance, $top->score, $second, $candidats, 'reconnu');
    }
}
