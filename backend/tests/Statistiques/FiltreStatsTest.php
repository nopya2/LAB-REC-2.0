<?php

declare(strict_types=1);

namespace App\Tests\Statistiques;

use App\Statistiques\FiltreStats;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class FiltreStatsTest extends TestCase
{
    public function testUneJourneeSEntendALHeureDeLibreville(): void
    {
        $f = FiltreStats::depuisRequete(new Request(['du' => '2026-03-14', 'au' => '2026-03-14']), 2, new \DateTimeZone('Africa/Libreville'));

        // Le 14 mars à Libreville (UTC+1) va du 13 à 23:00 UTC au 14 à 23:00 UTC (exclu).
        self::assertSame('2026-03-13T23:00:00+00:00', $f->du->format(DATE_ATOM));
        self::assertSame('2026-03-14T23:00:00+00:00', $f->au->format(DATE_ATOM));
        self::assertSame('du 14/03/2026 au 14/03/2026', $f->libellePeriode());
    }

    public function testSansFuseauLesDatesSontEnUtc(): void
    {
        $f = FiltreStats::depuisRequete(new Request(['du' => '2026-03-14']), 1);

        self::assertSame('2026-03-14T00:00:00+00:00', $f->du->format(DATE_ATOM));
        self::assertNull($f->au);
    }
}
