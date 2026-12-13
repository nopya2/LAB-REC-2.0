<?php

declare(strict_types=1);

namespace App\Redevance;

/**
 * Période de facturation calendaire (mois, trimestre ou année civile), en dates locales (heure de Libreville).
 * Les dates sont des jours sans heure : début et fin inclus.
 */
final class Periode
{
    public const MENSUELLE = 'mensuelle';
    public const TRIMESTRIELLE = 'trimestrielle';
    public const ANNUELLE = 'annuelle';
    public const PERIODICITES = [self::MENSUELLE, self::TRIMESTRIELLE, self::ANNUELLE];

    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    private function __construct(
        public readonly string $periodicite,
        public readonly \DateTimeImmutable $debut,
        public readonly \DateTimeImmutable $fin,
    ) {
    }

    /** La période de cette périodicité qui contient le jour donné. */
    public static function contenant(string $periodicite, \DateTimeInterface $jour): self
    {
        $a = (int) $jour->format('Y');
        $m = (int) $jour->format('n');
        $premierMois = match ($periodicite) {
            self::MENSUELLE => $m,
            self::TRIMESTRIELLE => intdiv($m - 1, 3) * 3 + 1,
            self::ANNUELLE => 1,
            default => throw new \InvalidArgumentException("Périodicité inconnue : $periodicite"),
        };
        $debut = self::jour(\sprintf('%04d-%02d-01', $a, $premierMois));
        $nbMois = ['mensuelle' => 1, 'trimestrielle' => 3, 'annuelle' => 12][$periodicite];

        return new self($periodicite, $debut, $debut->modify("+$nbMois months -1 day"));
    }

    /** « 2026-11 » (mois), « 2026-T3 » (trimestre) ou « 2026 » (année). */
    public static function depuisCode(string $code): self
    {
        if (preg_match('/^(\d{4})-(\d{2})$/', $code, $r) && (int) $r[2] >= 1 && (int) $r[2] <= 12) {
            return self::contenant(self::MENSUELLE, self::jour("$r[1]-$r[2]-01"));
        }
        if (preg_match('/^(\d{4})-T([1-4])$/i', $code, $r)) {
            return self::contenant(self::TRIMESTRIELLE, self::jour(\sprintf('%s-%02d-01', $r[1], ((int) $r[2] - 1) * 3 + 1)));
        }
        if (preg_match('/^(\d{4})$/', $code, $r)) {
            return self::contenant(self::ANNUELLE, self::jour("$r[1]-01-01"));
        }
        throw new \InvalidArgumentException("Période invalide : « $code » (attendu 2026-11, 2026-T3 ou 2026).");
    }

    /** Jour calendaire « AAAA-MM-JJ » (minuit, sans fuseau significatif). */
    public static function jour(string $ymd): \DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new \DateTimeZone('UTC'));
        if ($d === false || $d->format('Y-m-d') !== $ymd) {
            throw new \InvalidArgumentException("Date invalide : « $ymd » (attendu AAAA-MM-JJ).");
        }

        return $d;
    }

    /** Le premier jour d'une période de cette périodicité ? (Une version de barème ne commence qu'à ces dates.) */
    public static function estDebutDePeriode(string $periodicite, \DateTimeInterface $jour): bool
    {
        return self::contenant($periodicite, $jour)->debut->format('Y-m-d') === $jour->format('Y-m-d');
    }

    public function code(): string
    {
        return match ($this->periodicite) {
            self::MENSUELLE => $this->debut->format('Y-m'),
            self::TRIMESTRIELLE => $this->debut->format('Y').'-T'.(intdiv((int) $this->debut->format('n') - 1, 3) + 1),
            default => $this->debut->format('Y'),
        };
    }

    public function libelle(): string
    {
        $a = $this->debut->format('Y');

        return match ($this->periodicite) {
            self::MENSUELLE => self::MOIS[(int) $this->debut->format('n') - 1].' '.$a,
            self::TRIMESTRIELLE => (intdiv((int) $this->debut->format('n') - 1, 3) + 1).'e trimestre '.$a,
            default => 'année '.$a,
        };
    }

    public function suivante(): self
    {
        return self::contenant($this->periodicite, $this->fin->modify('+1 day'));
    }

    public function precedente(): self
    {
        return self::contenant($this->periodicite, $this->debut->modify('-1 day'));
    }

    public function contient(\DateTimeInterface $jour): bool
    {
        $j = $jour->format('Y-m-d');

        return $j >= $this->debut->format('Y-m-d') && $j <= $this->fin->format('Y-m-d');
    }

    /** Premier instant de la période (minuit local), en UTC, pour interroger les diffusions. */
    public function debutUtc(\DateTimeZone $fuseau): \DateTimeImmutable
    {
        return self::minuitUtc($this->debut, $fuseau);
    }

    /** Premier instant APRÈS la période (borne exclue), en UTC. */
    public function finExclueUtc(\DateTimeZone $fuseau): \DateTimeImmutable
    {
        return self::minuitUtc($this->fin->modify('+1 day'), $fuseau);
    }

    private static function minuitUtc(\DateTimeImmutable $jour, \DateTimeZone $fuseau): \DateTimeImmutable
    {
        return (new \DateTimeImmutable($jour->format('Y-m-d').' 00:00:00', $fuseau))->setTimezone(new \DateTimeZone('UTC'));
    }
}
