<?php

declare(strict_types=1);

namespace App\TempsReel;

/**
 * Publication d'événements temps réel vers le backoffice (hub Mercure en production).
 * Une publication qui échoue ne doit jamais faire échouer l'opération métier qui l'a déclenchée.
 */
interface Diffuseur
{
    /** Sujet des événements de surveillance des appareils (abonnement réservé aux utilisateurs connectés). */
    public const SUJET_APPAREILS = 'https://labrec.local/appareils';

    /** @param array<string, mixed> $donnees */
    public function publier(string $sujet, array $donnees): void;
}
