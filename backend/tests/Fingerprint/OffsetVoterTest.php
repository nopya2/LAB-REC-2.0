<?php

declare(strict_types=1);

namespace App\Tests\Fingerprint;

use App\Fingerprint\Fingerprinter;
use App\Fingerprint\InMemoryIndex;
use App\Fingerprint\OffsetVoter;
use PHPUnit\Framework\TestCase;

final class OffsetVoterTest extends TestCase
{
    public function testDesVotesAlignesBattentDesVotesDisperses(): void
    {
        $votes = [];
        // Oeuvre 1 : 40 hashes, tous au décalage 120.
        for ($i = 0; $i < 40; ++$i) {
            $votes[] = [1, 120, 1];
        }
        // Oeuvre 2 : 100 hashes communs mais à des décalages aléatoires.
        for ($i = 0; $i < 100; ++$i) {
            $votes[] = [2, $i * 7, 1];
        }
        $rang = (new OffsetVoter())->rank($votes, 200);

        self::assertSame(1, $rang[0]->oeuvreId);
        self::assertSame(40, $rang[0]->score);
        self::assertSame(120, $rang[0]->deltaFrames);
        self::assertEqualsWithDelta(0.2, $rang[0]->ratio, 1e-9);
        self::assertSame(2, $rang[1]->oeuvreId);
        self::assertLessThanOrEqual(3, $rang[1]->score);
    }

    public function testLesDecalagesVoisinsSontRegroupes(): void
    {
        // Le désalignement des trames répartit les votes sur Δ et Δ+1.
        $rang = (new OffsetVoter())->rank([[7, 50, 12], [7, 51, 9], [8, 10, 15]], 100);

        self::assertSame(7, $rang[0]->oeuvreId);
        self::assertSame(21, $rang[0]->score);
    }

    public function testUnMotifRepetitifNeGonflePasLeScore(): void
    {
        // La même paire (même hash) répétée à chaque temps, dans la référence et dans l'extrait.
        $h = Fingerprinter::packHash(10, 12, 20);
        $index = new InMemoryIndex();
        $index->add('boucle', array_map(static fn (int $i) => [$h, $i * 20], range(0, 50)));
        $extrait = array_map(static fn (int $i) => [$h, $i * 20], range(0, 20));

        $rang = (new OffsetVoter())->rank($index->votes($extrait), count($extrait));

        // Compter les occurrences donnerait 21 ; on compte les valeurs distinctes : 1 (±1 regroupé).
        self::assertLessThanOrEqual(3, $rang[0]->score);
    }

    public function testAucunVoteAucunCandidat(): void
    {
        self::assertSame([], (new OffsetVoter())->rank([], 0));
    }

    public function testLeHashEmpaqueteLesTroisChamps(): void
    {
        $h = Fingerprinter::packHash(480, 6, 63);
        self::assertSame(480, $h >> 15);
        self::assertSame(6, ($h >> 6) & 0x1FF);
        self::assertSame(63, $h & 0x3F);
        self::assertLessThan(1 << 24, $h);
    }
}
