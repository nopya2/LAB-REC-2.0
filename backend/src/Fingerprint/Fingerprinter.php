<?php

declare(strict_types=1);

namespace App\Fingerprint;

use App\Fingerprint\FingerprintConfig as C;

/**
 * Empreinte audio façon « landmark » (Wang 2003) :
 *  1. spectrogramme (Hann 1024, pas 256, 11 025 Hz) en dB ;
 *  2. pics = maxima locaux 2D (±PEAK_DF bins × ±PEAK_DT trames) au-dessus d'un seuil ;
 *  3. chaque pic (ancre) est apparié aux FAN_OUT pics suivants de sa zone cible ;
 *  4. hash 24 bits = f1 (9 bits) | f2 (9 bits) | Δt (6 bits), associé à la trame de l'ancre.
 *
 * Traitement en flux : la mémoire est O(PEAK_DT × nb bins), quel que soit la durée du morceau.
 * Algorithme identique à android/fingerprint (Kotlin) : voir docs/fingerprint-spec.md.
 */
final class Fingerprinter
{
    private RealFft $fft;
    /** @var list<float> */
    private array $window = [];
    private float $dbOffset;

    public function __construct()
    {
        $n = C::FFT_SIZE;
        $this->fft = new RealFft($n);
        for ($i = 0; $i < $n; ++$i) {
            $this->window[$i] = 0.5 - 0.5 * cos(2.0 * M_PI * $i / $n);
        }
        // Normalisation : une sinusoïde pleine échelle donne ≈ 0 dB.
        $this->dbOffset = 20.0 * log10($n / 4.0);
    }

    /**
     * @param list<float> $samples PCM mono 11 025 Hz, valeurs dans [-1, 1]
     *
     * @return list<array{0:int,1:int}> liste de [hash, trame de l'ancre]
     */
    public function fingerprint(array $samples): array
    {
        return self::hashPeaks($this->peaks($samples));
    }

    /**
     * @param list<float> $samples
     *
     * @return list<array{0:int,1:int}> pics [trame, bin], triés par trame puis bin
     */
    public function peaks(array $samples): array
    {
        $n = count($samples);
        if ($n < C::FFT_SIZE) {
            return [];
        }
        $nFrames = 1 + intdiv($n - C::FFT_SIZE, C::HOP);
        $dt = C::PEAK_DT;

        $spec = [];   // trame => dB des bins MIN..MAX
        $fmax = [];   // trame => maximum glissant en fréquence
        $cands = [];  // trame => bins candidats
        $peaks = [];

        for ($t = 0; $t < $nFrames; ++$t) {
            [$spec[$t], $fmax[$t], $cands[$t]] = $this->analyseFrame($samples, $t * C::HOP);
            $c = $t - $dt;
            if ($c >= 0) {
                $this->confirmPeaks($c, $nFrames, $spec, $fmax, $cands, $peaks);
                unset($spec[$c - $dt], $fmax[$c - $dt], $cands[$c - $dt]);
            }
        }
        for ($c = max(0, $nFrames - $dt); $c < $nFrames; ++$c) {
            $this->confirmPeaks($c, $nFrames, $spec, $fmax, $cands, $peaks);
        }

        return $peaks;
    }

    /**
     * @param list<array{0:int,1:int}> $peaks
     *
     * @return list<array{0:int,1:int}>
     */
    public static function hashPeaks(array $peaks): array
    {
        $hashes = [];
        $count = count($peaks);
        for ($i = 0; $i < $count; ++$i) {
            [$t1, $f1] = $peaks[$i];
            $pairs = 0;
            for ($j = $i + 1; $j < $count && $pairs < C::FAN_OUT; ++$j) {
                [$t2, $f2] = $peaks[$j];
                $d = $t2 - $t1;
                if ($d > C::TARGET_DT) {
                    break;
                }
                if ($d < C::TARGET_DT_MIN || abs($f2 - $f1) > C::TARGET_DF) {
                    continue;
                }
                $hashes[] = [self::packHash($f1, $f2, $d), $t1];
                ++$pairs;
            }
        }

        return $hashes;
    }

    public static function packHash(int $f1, int $f2, int $dt): int
    {
        return (($f1 & 0x1FF) << 15) | (($f2 & 0x1FF) << 6) | ($dt & 0x3F);
    }

    /**
     * @param list<float> $samples
     *
     * @return array{0:list<float>,1:list<float>,2:list<int>}
     */
    private function analyseFrame(array $samples, int $offset): array
    {
        $n = C::FFT_SIZE;
        $w = $this->window;
        $frame = [];
        for ($i = 0; $i < $n; ++$i) {
            $frame[$i] = $samples[$offset + $i] * $w[$i];
        }
        $power = $this->fft->powerSpectrum($frame);

        $lo = C::MIN_BIN;
        $nb = C::MAX_BIN - $lo + 1;
        $db = [];
        $sum = 0.0;
        for ($k = 0; $k < $nb; ++$k) {
            $v = 10.0 * log10($power[$lo + $k] + 1e-20) - $this->dbOffset;
            $db[$k] = $v;
            $sum += $v;
        }
        $mean = $sum / $nb;

        // Maximum glissant ±PEAK_DF (naïf, mais nb et PEAK_DF sont petits).
        $df = C::PEAK_DF;
        $mx = [];
        for ($k = 0; $k < $nb; ++$k) {
            $a = $k - $df < 0 ? 0 : $k - $df;
            $b = $k + $df >= $nb ? $nb - 1 : $k + $df;
            $m = $db[$a];
            for ($j = $a + 1; $j <= $b; ++$j) {
                if ($db[$j] > $m) {
                    $m = $db[$j];
                }
            }
            $mx[$k] = $m;
        }

        $threshold = max($mean + C::PEAK_MIN_DB_ABOVE_MEAN, C::PEAK_ABS_FLOOR_DB);
        $cands = [];
        for ($k = 0; $k < $nb; ++$k) {
            if ($db[$k] >= $mx[$k] && $db[$k] >= $threshold) {
                $cands[] = $k;
            }
        }

        return [$db, $mx, $cands];
    }

    /**
     * @param array<int,list<float>> $spec
     * @param array<int,list<float>> $fmax
     * @param array<int,list<int>>   $cands
     * @param list<array{0:int,1:int}> $peaks
     */
    private function confirmPeaks(int $c, int $nFrames, array $spec, array $fmax, array $cands, array &$peaks): void
    {
        $dt = C::PEAK_DT;
        $from = max(0, $c - $dt);
        $to = min($nFrames - 1, $c + $dt);
        foreach ($cands[$c] as $k) {
            $v = $spec[$c][$k];
            $ok = true;
            for ($t = $from; $t <= $to; ++$t) {
                if ($t !== $c && $fmax[$t][$k] > $v) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $peaks[] = [$c, $k + C::MIN_BIN];
            }
        }
    }
}
