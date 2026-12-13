<?php

declare(strict_types=1);

namespace App\Demo;

/**
 * Simule la captation d'un morceau par le micro d'un téléphone posé dans un maquis :
 * réverbération de la salle, enceinte et micro bas de gamme (passe-bande),
 * brouhaha de conversations + bruit de fond au rapport signal/bruit voulu,
 * gain aléatoire, écrêtage et quantification 16 bits.
 */
final class BarSimulator
{
    private const SR = 11025;

    /**
     * @param list<float> $clean
     *
     * @return list<float>
     */
    public static function record(array $clean, float $snrDb, Rng $rng): array
    {
        $x = self::reverb($clean, 0.35);
        $x = self::highpass($x, 180.0);
        $x = self::lowpass($x, 3800.0);
        $x = self::lowpass($x, 3800.0);

        $noise = self::crowd(count($x), $rng);
        $ps = self::power($x);
        $pn = self::power($noise);
        $k = sqrt($ps / ($pn * 10 ** ($snrDb / 10)));

        $gain = 0.3 + 0.6 * $rng->float();
        $out = [];
        foreach ($x as $i => $v) {
            $s = $gain * ($v + $k * $noise[$i]);
            $s = max(-1.0, min(1.0, $s));
            $out[$i] = round($s * 32767) / 32767;
        }

        return $out;
    }

    /**
     * @param list<float> $x
     *
     * @return list<float>
     */
    public static function reverb(array $x, float $wet): array
    {
        $combs = [[283, 0.77], [307, 0.75], [331, 0.73], [359, 0.71]];
        $n = count($x);
        $acc = array_fill(0, $n, 0.0);
        foreach ($combs as [$d, $g]) {
            $buf = array_fill(0, $n, 0.0);
            for ($i = 0; $i < $n; ++$i) {
                $buf[$i] = $x[$i] + ($i >= $d ? $g * $buf[$i - $d] : 0.0);
                $acc[$i] += $buf[$i] * 0.25;
            }
        }
        foreach ([[139, 0.7], [109, 0.7]] as [$d, $g]) {
            $y = array_fill(0, $n, 0.0);
            for ($i = 0; $i < $n; ++$i) {
                $xd = $i >= $d ? $acc[$i - $d] : 0.0;
                $yd = $i >= $d ? $y[$i - $d] : 0.0;
                $y[$i] = -$g * $acc[$i] + $xd + $g * $yd;
            }
            $acc = $y;
        }
        $out = [];
        for ($i = 0; $i < $n; ++$i) {
            $out[$i] = (1 - $wet) * $x[$i] + $wet * $acc[$i];
        }

        return $out;
    }

    /**
     * Brouhaha : plusieurs « voix » (bruit filtré autour des formants, modulé au
     * rythme des syllabes) + bruit rose de fond (ventilation, verres, rue).
     *
     * @return list<float>
     */
    public static function crowd(int $n, Rng $rng): array
    {
        $out = array_fill(0, $n, 0.0);
        for ($v = 0; $v < 8; ++$v) {
            $fc = 250 + 1200 * $rng->float();
            $rate = 3 + 4 * $rng->float();
            $amp = 0.5 + $rng->float();
            $pitch = 100 + 150 * $rng->float();
            [$b0, $b1, $b2, $a1, $a2] = self::bandpassCoeffs($fc, 1.5);
            $x1 = $x2 = $y1 = $y2 = 0.0;
            $phase = $rng->float() * 2 * M_PI;
            $talking = 1.0;
            for ($i = 0; $i < $n; ++$i) {
                if ($i % 2205 === 0) {
                    $talking = $rng->float() < 0.7 ? 1.0 : 0.0;
                }
                $src = $rng->gauss() * 0.5 + (fmod($i * $pitch / self::SR, 1.0) < 0.1 ? 1.0 : 0.0);
                $y = $b0 * $src + $b1 * $x1 + $b2 * $x2 - $a1 * $y1 - $a2 * $y2;
                $x2 = $x1;
                $x1 = $src;
                $y2 = $y1;
                $y1 = $y;
                $syll = 0.5 + 0.5 * sin($phase + 2 * M_PI * $rate * $i / self::SR);
                $out[$i] += $amp * $talking * $syll * $syll * $y;
            }
        }
        // Bruit rose (filtre de Paul Kellet).
        $b = array_fill(0, 7, 0.0);
        $pinkGain = sqrt(self::power($out)) * 0.6;
        $pink = [];
        $pp = 0.0;
        for ($i = 0; $i < $n; ++$i) {
            $w = $rng->gauss();
            $b[0] = 0.99886 * $b[0] + $w * 0.0555179;
            $b[1] = 0.99332 * $b[1] + $w * 0.0750759;
            $b[2] = 0.96900 * $b[2] + $w * 0.1538520;
            $b[3] = 0.86650 * $b[3] + $w * 0.3104856;
            $b[4] = 0.55000 * $b[4] + $w * 0.5329522;
            $b[5] = -0.7616 * $b[5] - $w * 0.0168980;
            $pink[$i] = $b[0] + $b[1] + $b[2] + $b[3] + $b[4] + $b[5] + $b[6] + $w * 0.5362;
            $b[6] = $w * 0.115926;
            $pp += $pink[$i] * $pink[$i];
        }
        $pk = $pinkGain / sqrt($pp / max(1, $n));
        for ($i = 0; $i < $n; ++$i) {
            $out[$i] += $pk * $pink[$i];
        }

        return $out;
    }

    /** @param list<float> $x */
    public static function power(array $x): float
    {
        $s = 0.0;
        foreach ($x as $v) {
            $s += $v * $v;
        }

        return $s / max(1, count($x));
    }

    /** @return array{0:float,1:float,2:float,3:float,4:float} */
    private static function bandpassCoeffs(float $fc, float $q): array
    {
        $w0 = 2 * M_PI * $fc / self::SR;
        $alpha = sin($w0) / (2 * $q);
        $a0 = 1 + $alpha;

        return [$alpha / $a0, 0.0, -$alpha / $a0, -2 * cos($w0) / $a0, (1 - $alpha) / $a0];
    }

    /**
     * @param list<float> $x
     *
     * @return list<float>
     */
    private static function lowpass(array $x, float $fc): array
    {
        $w0 = 2 * M_PI * $fc / self::SR;
        $alpha = sin($w0) / (2 * M_SQRT1_2);
        $c = cos($w0);
        $a0 = 1 + $alpha;
        $b0 = (1 - $c) / 2 / $a0;
        $b1 = (1 - $c) / $a0;
        $b2 = $b0;
        $a1 = -2 * $c / $a0;
        $a2 = (1 - $alpha) / $a0;
        $x1 = $x2 = $y1 = $y2 = 0.0;
        $out = [];
        foreach ($x as $i => $v) {
            $y = $b0 * $v + $b1 * $x1 + $b2 * $x2 - $a1 * $y1 - $a2 * $y2;
            $x2 = $x1;
            $x1 = $v;
            $y2 = $y1;
            $y1 = $y;
            $out[$i] = $y;
        }

        return $out;
    }

    /**
     * @param list<float> $x
     *
     * @return list<float>
     */
    private static function highpass(array $x, float $fc): array
    {
        $rc = 1 / (2 * M_PI * $fc);
        $a = $rc / ($rc + 1 / self::SR);
        $out = [];
        $prevX = 0.0;
        $prevY = 0.0;
        foreach ($x as $i => $v) {
            $prevY = $a * ($prevY + $v - $prevX);
            $prevX = $v;
            $out[$i] = $prevY;
        }

        return $out;
    }
}
