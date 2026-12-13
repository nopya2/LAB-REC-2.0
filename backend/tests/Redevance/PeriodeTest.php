<?php

declare(strict_types=1);

namespace App\Tests\Redevance;

use App\Redevance\Periode;
use PHPUnit\Framework\TestCase;

final class PeriodeTest extends TestCase
{
    public function testPeriodesContenantUnJour(): void
    {
        $j = Periode::jour('2026-11-18');
        $m = Periode::contenant(Periode::MENSUELLE, $j);
        self::assertSame(['2026-11-01', '2026-11-30', '2026-11', 'novembre 2026'], [$m->debut->format('Y-m-d'), $m->fin->format('Y-m-d'), $m->code(), $m->libelle()]);
        $t = Periode::contenant(Periode::TRIMESTRIELLE, $j);
        self::assertSame(['2026-10-01', '2026-12-31', '2026-T4', '4e trimestre 2026'], [$t->debut->format('Y-m-d'), $t->fin->format('Y-m-d'), $t->code(), $t->libelle()]);
        $a = Periode::contenant(Periode::ANNUELLE, $j);
        self::assertSame(['2026-01-01', '2026-12-31', '2026'], [$a->debut->format('Y-m-d'), $a->fin->format('Y-m-d'), $a->code()]);
        self::assertSame('2028-02-29', Periode::contenant(Periode::MENSUELLE, Periode::jour('2028-02-10'))->fin->format('Y-m-d'));
    }

    public function testCodesSuivanteEtPrecedente(): void
    {
        self::assertSame('2026-T3', Periode::depuisCode('2026-t3')->code());
        self::assertSame('2027-01', Periode::depuisCode('2026-12')->suivante()->code());
        self::assertSame('2025-T4', Periode::depuisCode('2026-T1')->precedente()->code());
        self::assertTrue(Periode::depuisCode('2026-02')->contient(Periode::jour('2026-02-28')));
        self::assertFalse(Periode::depuisCode('2026-02')->contient(Periode::jour('2026-03-01')));
        $this->expectException(\InvalidArgumentException::class);
        Periode::depuisCode('2026-13');
    }

    public function testDebutDePeriode(): void
    {
        self::assertTrue(Periode::estDebutDePeriode(Periode::TRIMESTRIELLE, Periode::jour('2026-07-01')));
        self::assertFalse(Periode::estDebutDePeriode(Periode::TRIMESTRIELLE, Periode::jour('2026-08-01')));
        self::assertTrue(Periode::estDebutDePeriode(Periode::MENSUELLE, Periode::jour('2026-08-01')));
        self::assertFalse(Periode::estDebutDePeriode(Periode::MENSUELLE, Periode::jour('2026-08-02')));
    }

    public function testBornesUtcSelonLeFuseauLocal(): void
    {
        $p = Periode::depuisCode('2026-11');
        $tz = new \DateTimeZone('Africa/Libreville'); // UTC+1
        self::assertSame('2026-10-31 23:00:00', $p->debutUtc($tz)->format('Y-m-d H:i:s'));
        self::assertSame('2026-11-30 23:00:00', $p->finExclueUtc($tz)->format('Y-m-d H:i:s'));
    }
}
