<?php

declare(strict_types=1);

namespace App\Demo;

/**
 * Générateur déterministe de « morceaux » synthétiques (basse, nappes, mélodie,
 * batterie, structure couplet/refrain répétée) pour tester l'empreinte sans
 * dépendre de fichiers audio protégés par le droit d'auteur.
 */
final class SongSynth
{
    private const SR = 11025;

    /** @return list<float> */
    public static function song(int $seed, float $seconds): array
    {
        $rng = new Rng($seed);
        $n = (int) ($seconds * self::SR);
        $out = array_fill(0, $n, 0.0);

        $bpm = 80 + $rng->int(0, 60);
        $beat = 60.0 / $bpm;
        $root = 45 + $rng->int(0, 12);
        $scale = $rng->int(0, 1) === 0 ? [0, 2, 4, 5, 7, 9, 11] : [0, 2, 3, 5, 7, 8, 10];
        $degrees = [[0, 3, 4, 0], [5, 3, 0, 4], [0, 5, 3, 4], [3, 4, 0, 5]];
        $sections = [$degrees[$rng->int(0, 3)], $degrees[$rng->int(0, 3)]];
        $motifs = [];
        foreach ([0, 1] as $s) {
            for ($i = 0; $i < 8; ++$i) {
                $motifs[$s][$i] = $rng->int(0, 9);
            }
        }

        $bar = 4 * $beat;
        $nBars = (int) ceil($seconds / $bar);
        for ($b = 0; $b < $nBars; ++$b) {
            $section = intdiv($b, 4) % 2;
            $deg = $sections[$section][$b % 4];
            $chordRoot = $root + $scale[$deg % 7];
            $t0 = $b * $bar;

            // Nappe : accord de 3 notes tenu sur la mesure.
            foreach ([0, 2, 4] as $iv) {
                $midi = $root + 12 + self::degree($scale, $deg + $iv);
                self::tone($out, $t0, $bar, self::hz($midi), 0.05, [1.0, 0.5, 0.25], 0.3, 1.5);
            }
            for ($q = 0; $q < 4; ++$q) {
                $tb = $t0 + $q * $beat;
                // Basse
                self::tone($out, $tb, $beat * 0.9, self::hz($chordRoot - 12), 0.22, [1.0, 0.5, 0.33, 0.25], 0.01, 4.0);
                // Batterie
                if ($q % 2 === 0) {
                    self::kick($out, $tb);
                } else {
                    self::snare($out, $tb, $rng);
                }
                self::hat($out, $tb, $rng);
                self::hat($out, $tb + $beat / 2, $rng);
            }
            // Mélodie : motif de la section, avec variations aléatoires.
            for ($e = 0; $e < 8; ++$e) {
                if ($rng->float() < 0.2) {
                    continue;
                }
                $step = $motifs[$section][$e] + ($rng->float() < 0.25 ? $rng->int(-2, 2) : 0);
                $midi = $root + 24 + self::degree($scale, max(0, $step));
                self::tone($out, $t0 + $e * $beat / 2, $beat / 2 * 0.95, self::hz($midi), 0.12, [1.0, 0.6, 0.4, 0.2, 0.1], 0.01, 6.0, 5.0);
            }
        }

        $peak = 1e-9;
        foreach ($out as $v) {
            $peak = max($peak, abs($v));
        }
        $g = 0.8 / $peak;
        foreach ($out as $i => $v) {
            $out[$i] = $v * $g;
        }

        return $out;
    }

    /** @param list<int> $scale */
    private static function degree(array $scale, int $d): int
    {
        return 12 * intdiv($d, 7) + $scale[$d % 7];
    }

    private static function hz(float $midi): float
    {
        return 440.0 * 2 ** (($midi - 69) / 12);
    }

    /**
     * @param list<float> $out
     * @param list<float> $harmonics
     */
    private static function tone(array &$out, float $start, float $dur, float $f0, float $amp, array $harmonics, float $attack, float $decay, float $vibrato = 0.0): void
    {
        $i0 = (int) ($start * self::SR);
        $len = (int) ($dur * self::SR);
        $n = count($out);
        $nyq = self::SR / 2 - 200;
        $ph = array_fill(0, count($harmonics), 0.0);
        for ($i = 0; $i < $len && $i0 + $i < $n; ++$i) {
            $t = $i / self::SR;
            $env = min(1.0, $t / $attack) * exp(-$decay * $t) * min(1.0, ($len - $i) / 200);
            $f = $f0 * (1 + 0.004 * sin(2 * M_PI * $vibrato * $t));
            $s = 0.0;
            foreach ($harmonics as $h => $a) {
                $fh = $f * ($h + 1);
                if ($fh >= $nyq) {
                    break;
                }
                $ph[$h] += 2 * M_PI * $fh / self::SR;
                $s += $a * sin($ph[$h]);
            }
            $out[$i0 + $i] += $amp * $env * $s;
        }
    }

    /** @param list<float> $out */
    private static function kick(array &$out, float $start): void
    {
        $i0 = (int) ($start * self::SR);
        $n = count($out);
        $ph = 0.0;
        for ($i = 0; $i < 0.18 * self::SR && $i0 + $i < $n; ++$i) {
            $t = $i / self::SR;
            $ph += 2 * M_PI * (50 + 90 * exp(-30 * $t)) / self::SR;
            $out[$i0 + $i] += 0.5 * exp(-18 * $t) * sin($ph);
        }
    }

    /** @param list<float> $out */
    private static function snare(array &$out, float $start, Rng $rng): void
    {
        $i0 = (int) ($start * self::SR);
        $n = count($out);
        for ($i = 0; $i < 0.15 * self::SR && $i0 + $i < $n; ++$i) {
            $t = $i / self::SR;
            $out[$i0 + $i] += 0.25 * exp(-25 * $t) * ($rng->gauss() * 0.7 + sin(2 * M_PI * 190 * $t));
        }
    }

    /** @param list<float> $out */
    private static function hat(array &$out, float $start, Rng $rng): void
    {
        $i0 = (int) ($start * self::SR);
        $n = count($out);
        $prev = 0.0;
        for ($i = 0; $i < 0.04 * self::SR && $i0 + $i < $n; ++$i) {
            $w = $rng->gauss();
            $out[$i0 + $i] += 0.06 * exp(-90 * $i / self::SR) * ($w - $prev);
            $prev = $w;
        }
    }
}
