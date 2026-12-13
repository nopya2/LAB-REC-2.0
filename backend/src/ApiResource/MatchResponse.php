<?php

declare(strict_types=1);

namespace App\ApiResource;

/** Réponse de POST /api/match. */
final class MatchResponse
{
    public bool $reconnu = false;

    /** @var array{id:int,titre:string,artiste:string,isrc:?string}|null */
    public ?array $oeuvre = null;

    /** Hashes alignés sur le meilleur décalage. */
    public int $score = 0;

    /** Score de la 2e oeuvre (pour juger de la netteté). */
    public int $scoreSecond = 0;

    /** Confiance 0..1. */
    public float $confiance = 0.0;

    /** Position estimée de la fenêtre dans l'oeuvre (s). */
    public ?float $decalageSecondes = null;

    /** @var array{id:int,debut:string,fin:string,nbDetections:int,nouvelle:bool}|null */
    public ?array $diffusion = null;

    /** Pourquoi la fenêtre est (ou n'est pas) reconnue. */
    public string $motif = '';

    /** @var array{scoreMin:int,margeMin:float} */
    public array $seuils = ['scoreMin' => 0, 'margeMin' => 0.0];

    public int $nbHashes = 0;

    /** true si ce (appareil, capturedAt) avait déjà été traité (renvoi de la file hors ligne). */
    public bool $dejaTraite = false;

    public int $dureeTraitementMs = 0;
}
