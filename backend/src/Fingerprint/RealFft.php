<?php

declare(strict_types=1);

namespace App\Fingerprint;

/**
 * FFT réelle de taille N (puissance de 2), calculée via une FFT complexe de taille N/2.
 * Renvoie le spectre de puissance |X[k]|² pour k = 0..N/2.
 */
final class RealFft
{
    private int $n;
    private int $m;
    /** @var list<int> */
    private array $bitRev = [];
    /** @var list<float> */
    private array $twRe = [];
    /** @var list<float> */
    private array $twIm = [];
    /** @var list<float> */
    private array $postRe = [];
    /** @var list<float> */
    private array $postIm = [];

    public function __construct(int $n)
    {
        if ($n < 4 || ($n & ($n - 1)) !== 0) {
            throw new \InvalidArgumentException('La taille de la FFT doit être une puissance de 2.');
        }
        $this->n = $n;
        $this->m = $m = $n >> 1;

        $bits = (int) round(log($m, 2));
        for ($i = 0; $i < $m; ++$i) {
            $r = 0;
            for ($b = 0, $x = $i; $b < $bits; ++$b, $x >>= 1) {
                $r = ($r << 1) | ($x & 1);
            }
            $this->bitRev[$i] = $r;
        }
        for ($j = 0; $j < ($m >> 1); ++$j) {
            $a = -2.0 * M_PI * $j / $m;
            $this->twRe[$j] = cos($a);
            $this->twIm[$j] = sin($a);
        }
        for ($k = 0; $k <= $m; ++$k) {
            $a = -2.0 * M_PI * $k / $n;
            $this->postRe[$k] = cos($a);
            $this->postIm[$k] = sin($a);
        }
    }

    /**
     * @param list<float> $x N échantillons réels (déjà fenêtrés)
     *
     * @return list<float> puissance pour les bins 0..N/2
     */
    public function powerSpectrum(array $x): array
    {
        $m = $this->m;
        $re = [];
        $im = [];
        // Empaquetage : z[k] = x[2k] + i·x[2k+1], dans l'ordre bit-reverse.
        for ($k = 0; $k < $m; ++$k) {
            $r = $this->bitRev[$k];
            $re[$k] = $x[$r << 1];
            $im[$k] = $x[($r << 1) + 1];
        }

        // FFT complexe itérative radix-2 de taille M.
        $twRe = $this->twRe;
        $twIm = $this->twIm;
        for ($size = 2; $size <= $m; $size <<= 1) {
            $half = $size >> 1;
            $step = intdiv($m, $size);
            for ($start = 0; $start < $m; $start += $size) {
                for ($j = 0, $t = 0; $j < $half; ++$j, $t += $step) {
                    $a = $start + $j;
                    $b = $a + $half;
                    $wr = $twRe[$t];
                    $wi = $twIm[$t];
                    $br = $re[$b] * $wr - $im[$b] * $wi;
                    $bi = $re[$b] * $wi + $im[$b] * $wr;
                    $re[$b] = $re[$a] - $br;
                    $im[$b] = $im[$a] - $bi;
                    $re[$a] += $br;
                    $im[$a] += $bi;
                }
            }
        }

        // Post-traitement : X[k] = E[k] + W^k·O[k].
        $power = [];
        for ($k = 0; $k <= $m; ++$k) {
            $i1 = $k % $m;
            $i2 = ($m - $k) % $m;
            $zr = $re[$i1];
            $zi = $im[$i1];
            $cr = $re[$i2];
            $ci = -$im[$i2];
            $er = 0.5 * ($zr + $cr);
            $ei = 0.5 * ($zi + $ci);
            $or = 0.5 * ($zi - $ci);
            $oi = -0.5 * ($zr - $cr);
            $wr = $this->postRe[$k];
            $wi = $this->postIm[$k];
            $xr = $er + $wr * $or - $wi * $oi;
            $xi = $ei + $wr * $oi + $wi * $or;
            $power[$k] = $xr * $xr + $xi * $xi;
        }

        return $power;
    }

    public function size(): int
    {
        return $this->n;
    }
}
