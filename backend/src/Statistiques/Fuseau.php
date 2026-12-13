<?php

declare(strict_types=1);

namespace App\Statistiques;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Fuseau horaire du pays d'exploitation (APP_FUSEAU, par défaut Africa/Libreville, UTC+1).
 *
 * Les horodatages sont stockés et comparés en UTC (voir Kernel::boot) ; ce fuseau sert à tout ce
 * que lit un humain : bornes « du/au » des filtres, regroupement par jour/heure, exports CSV/PDF.
 */
final class Fuseau
{
    public readonly \DateTimeZone $tz;

    public function __construct(#[Autowire(env: 'APP_FUSEAU')] string $nom = 'Africa/Libreville')
    {
        $this->tz = new \DateTimeZone($nom);
    }

    public function nom(): string
    {
        return $this->tz->getName();
    }

    /** Date du jour dans le pays d'exploitation (jour calendaire, minuit UTC : voir App\Redevance\Periode::jour). */
    public function aujourdhui(): \DateTimeImmutable
    {
        return \App\Redevance\Periode::jour((new \DateTimeImmutable('now', $this->tz))->format('Y-m-d'));
    }

    /** Heure locale d'un instant UTC. */
    public function local(\DateTimeInterface $d): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($d)->setTimezone($this->tz);
    }
}
