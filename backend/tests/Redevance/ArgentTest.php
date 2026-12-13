<?php

declare(strict_types=1);

namespace App\Tests\Redevance;

use App\Redevance\Argent;
use PHPUnit\Framework\TestCase;

final class ArgentTest extends TestCase
{
    public function testConversionsEtArrondiAuFrancDemiVersLeHaut(): void
    {
        self::assertSame(1500050, Argent::versCentimes('15000.50'));
        self::assertSame(1500000, Argent::versCentimes(15000));
        self::assertNull(Argent::versCentimes(''));
        self::assertSame(12400, Argent::arrondiUnite(12350), '123,50 → 124');
        self::assertSame(12300, Argent::arrondiUnite(12349));
        self::assertSame(0, Argent::arrondiUnite(49));
        self::assertSame(1050, Argent::multiplier(4200, 0.25), 'arrondi au centime');
        self::assertSame("15\u{202F}000 XAF", Argent::format(1500000));
        self::assertSame("12,50 XAF", Argent::format(1250));
    }

    public function testRepartirRetombeExactementSurLeTotalAuFrancPres(): void
    {
        // 100 F en trois parts égales : 34 + 33 + 33 (le reste va au plus fort reste, puis à l'ordre d'origine).
        $parts = Argent::repartir(10000, ['a' => 1, 'b' => 1, 'c' => 1]);
        self::assertSame(10000, array_sum($parts));
        self::assertSame(['a' => 3400, 'b' => 3300, 'c' => 3300], $parts);
        foreach ($parts as $p) {
            self::assertSame(0, $p % 100, 'parts au franc');
        }
    }

    public function testRepartirSelonLesPoidsEtLePlusFortReste(): void
    {
        // 1 000 F selon 33,34 / 33,33 / 33,33 % : 333,4 / 333,3 / 333,3 → 334 / 333 / 333.
        $parts = Argent::repartir(100000, [3334, 3333, 3333]);
        self::assertSame([33400, 33300, 33300], $parts);

        // Plus fort reste : 7 F entre 3 poids 1/2/4 → 1/2/4 exactement.
        self::assertSame([100, 200, 400], Argent::repartir(700, [1, 2, 4]));
        // 10 F entre 60 % / 40 % → 6 / 4 ; 1 F entre 50/50 → le premier (à égalité de reste et de poids).
        self::assertSame([600, 400], Argent::repartir(1000, [60, 40]));
        self::assertSame([100, 0], Argent::repartir(100, [50, 50]));
    }

    public function testReliquatInferieurAuFrancAuPlusGrosPoidsEtPoidsNulsIgnores(): void
    {
        $parts = Argent::repartir(10050, ['x' => 1, 'y' => 3, 'z' => 0]);
        self::assertSame(10050, array_sum($parts));
        self::assertArrayNotHasKey('z', $parts);
        self::assertSame(['x' => 2500, 'y' => 7550], $parts);
        self::assertSame([], Argent::repartir(10000, [0, 0]));
    }

    public function testRepartirSurDeNombreusesPartsResteExact(): void
    {
        $poids = [];
        for ($i = 1; $i <= 37; ++$i) {
            $poids[] = $i * 7 % 13 + 1;
        }
        foreach ([0, 100, 9900, 123456700, 99999] as $total) {
            self::assertSame($total, array_sum(Argent::repartir($total, $poids)));
        }
    }
}
