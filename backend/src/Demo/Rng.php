<?php

declare(strict_types=1);

namespace App\Demo;

/** Générateur pseudo-aléatoire déterministe (xorshift64*), indépendant de la plateforme. */
final class Rng
{
    private int $state;
    private ?float $spare = null;

    public function __construct(int $seed)
    {
        $this->state = ($seed * 0x9E3779B1 + 0x7F4A7C15) | 1;
    }

    public function next(): int
    {
        $x = $this->state;
        $x ^= ($x << 13);
        $x ^= ($x >> 7) & 0x01FFFFFFFFFFFFFF;
        $x ^= ($x << 17);
        $this->state = $x;

        return ($x >> 11) & 0x1FFFFFFFFFFFFF; // 53 bits positifs
    }

    /** Flottant uniforme dans [0, 1). */
    public function float(): float
    {
        return $this->next() / 9007199254740992.0;
    }

    public function int(int $min, int $max): int
    {
        return $min + (int) floor($this->float() * ($max - $min + 1));
    }

    public function gauss(): float
    {
        if ($this->spare !== null) {
            $v = $this->spare;
            $this->spare = null;

            return $v;
        }
        do {
            $u = 2 * $this->float() - 1;
            $v = 2 * $this->float() - 1;
            $s = $u * $u + $v * $v;
        } while ($s >= 1 || $s == 0.0);
        $m = sqrt(-2 * log($s) / $s);
        $this->spare = $v * $m;

        return $u * $m;
    }
}
