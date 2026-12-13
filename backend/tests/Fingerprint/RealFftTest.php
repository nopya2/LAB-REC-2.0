<?php

declare(strict_types=1);

namespace App\Tests\Fingerprint;

use App\Fingerprint\RealFft;
use PHPUnit\Framework\TestCase;

final class RealFftTest extends TestCase
{
    public function testEgaleUneTransformeeDeFourierDiscreteNaive(): void
    {
        $n = 64;
        mt_srand(3);
        $x = [];
        for ($i = 0; $i < $n; ++$i) {
            $x[] = mt_rand() / mt_getrandmax() * 2 - 1;
        }
        $p = (new RealFft($n))->powerSpectrum($x);
        self::assertCount($n / 2 + 1, $p);
        for ($k = 0; $k <= $n / 2; ++$k) {
            $re = $im = 0.0;
            for ($t = 0; $t < $n; ++$t) {
                $re += $x[$t] * cos(2 * M_PI * $k * $t / $n);
                $im -= $x[$t] * sin(2 * M_PI * $k * $t / $n);
            }
            self::assertEqualsWithDelta($re * $re + $im * $im, $p[$k], 1e-9, "bin $k");
        }
    }

    public function testUneSinusoideTombeDansLeBonBin(): void
    {
        $n = 1024;
        $x = [];
        for ($i = 0; $i < $n; ++$i) {
            $x[] = sin(2 * M_PI * 100 * $i / $n);
        }
        $p = (new RealFft($n))->powerSpectrum($x);
        self::assertSame(100, array_search(max($p), $p, true));
    }

    public function testRefuseUneTailleQuiNEstPasUnePuissanceDeDeux(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new RealFft(1000);
    }
}
