<?php

declare(strict_types=1);

namespace App\Tests\Fingerprint;

use App\Fingerprint\Fingerprinter;
use App\Indexation\AudioDecoder;
use PHPUnit\Framework\TestCase;

/**
 * Garde-fou : l'algorithme PHP produit toujours exactement les vecteurs partagés avec
 * l'appli Android (docs/test-vectors). Si ce test échoue après une modification
 * volontaire de l'algorithme : incrémenter ALGO_VERSION (PHP et Kotlin), régénérer avec
 * « bin/console app:empreinte:vecteurs », et ré-indexer le catalogue.
 */
final class SharedVectorsTest extends TestCase
{
    private static function dir(): string
    {
        return dirname(__DIR__, 3).'/docs/test-vectors';
    }

    public function testLesPicsEtHashesDuVecteurPartageSontStables(): void
    {
        if (!is_file(self::dir().'/query.wav')) {
            self::markTestSkipped('docs/test-vectors absent (backend copié seul ?).');
        }
        $samples = AudioDecoder::lireWav(self::dir().'/query.wav');
        $peaks = (new Fingerprinter())->peaks($samples);

        self::assertSame(self::lire('query-peaks.txt'), $peaks);
        self::assertSame(self::lire('query-hashes.txt'), Fingerprinter::hashPeaks($peaks));
    }

    /** @return list<array{0:int,1:int}> */
    private static function lire(string $nom): array
    {
        $lignes = file(self::dir().'/'.$nom, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

        return array_map(static fn (string $l) => array_map('intval', explode(' ', $l)), $lignes);
    }
}
