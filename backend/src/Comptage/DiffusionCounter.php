<?php

declare(strict_types=1);

namespace App\Comptage;

use App\Entity\Appareil;
use App\Entity\Diffusion;
use App\Entity\Lieu;
use App\Entity\Oeuvre;

/**
 * Transforme des détections (fenêtres de 12 s toutes les 6 s, donc chevauchantes)
 * en diffusions : une diffusion par passage du titre dans le lieu.
 *
 * Règles :
 *  1. Une détection [t, t + durée] rejoint une diffusion du même titre au même lieu
 *     si elle la chevauche ou en est séparée de moins de ecartMax secondes.
 *     → deux fenêtres qui se chevauchent ne comptent jamais deux fois.
 *  2. …sauf si la diffusion ainsi étendue dépasserait la durée du titre + tolérance :
 *     le titre a alors été rejoué, c'est une nouvelle diffusion.
 *  3. L'ordre d'arrivée n'importe pas (file hors ligne, plusieurs téléphones) : une
 *     détection tardive qui comble le trou entre deux diffusions les fusionne,
 *     si le résultat respecte la règle 2.
 */
final class DiffusionCounter
{
    public function __construct(private readonly DiffusionStore $store)
    {
    }

    public function enregistrer(
        Oeuvre $oeuvre,
        Lieu $lieu,
        ?Appareil $appareil,
        \DateTimeImmutable $debutCapture,
        float $dureeCapture,
        int $score,
        float $confiance,
        ParametresComptage $p,
    ): ResultatComptage {
        $debut = $debutCapture;
        $fin = $debutCapture->modify(sprintf('+%d seconds', (int) round($dureeCapture)));

        $this->store->verrouiller($lieu, $oeuvre);
        $voisines = $this->store->voisines(
            $lieu,
            $oeuvre,
            $debut->modify(sprintf('-%d seconds', $p->ecartMaxSecondes)),
            $fin->modify(sprintf('+%d seconds', $p->ecartMaxSecondes)),
        );

        $compatibles = array_values(array_filter(
            $voisines,
            fn (Diffusion $d) => $this->tientDansLaDuree($oeuvre, min($d->getDebut(), $debut), max($d->getFin(), $fin), $p),
        ));

        if ($compatibles === []) {
            $diffusion = new Diffusion($oeuvre, $lieu, $appareil, $debut, $fin);
            $diffusion->absorber($debut, $fin, $score, $confiance);
            $this->store->ajouter($diffusion);

            return new ResultatComptage($diffusion, true);
        }

        // La plus proche de la détection (chevauchement maximal, puis écart minimal).
        usort($compatibles, fn (Diffusion $a, Diffusion $b) => $this->distance($a, $debut, $fin) <=> $this->distance($b, $debut, $fin));
        $cible = $compatibles[0];
        $cible->absorber($debut, $fin, $score, $confiance);

        // Règle 3 : la détection a peut-être relié la cible à une autre diffusion.
        $fusionnees = 0;
        foreach (array_slice($compatibles, 1) as $autre) {
            $ecart = $this->ecartSecondes($cible, $autre);
            if ($ecart <= $p->ecartMaxSecondes
                && $this->tientDansLaDuree($oeuvre, min($cible->getDebut(), $autre->getDebut()), max($cible->getFin(), $autre->getFin()), $p)) {
                $cible->fusionner($autre);
                $this->store->fusionner($autre, $cible);
                ++$fusionnees;
            }
        }

        return new ResultatComptage($cible, false, $fusionnees);
    }

    private function tientDansLaDuree(Oeuvre $oeuvre, \DateTimeImmutable $debut, \DateTimeImmutable $fin, ParametresComptage $p): bool
    {
        $duree = $oeuvre->getDureeSecondes();
        if ($duree === null || $duree <= 0) {
            return true;
        }

        return ($fin->getTimestamp() - $debut->getTimestamp()) <= $duree + $p->toleranceDureeSecondes;
    }

    /** Négatif = chevauchement (plus c'est négatif, plus il est grand) ; positif = écart en secondes. */
    private function distance(Diffusion $d, \DateTimeImmutable $debut, \DateTimeImmutable $fin): int
    {
        $chevauchement = min($d->getFin()->getTimestamp(), $fin->getTimestamp()) - max($d->getDebut()->getTimestamp(), $debut->getTimestamp());

        return -$chevauchement;
    }

    private function ecartSecondes(Diffusion $a, Diffusion $b): int
    {
        return max($a->getDebut()->getTimestamp(), $b->getDebut()->getTimestamp())
            - min($a->getFin()->getTimestamp(), $b->getFin()->getTimestamp());
    }
}
