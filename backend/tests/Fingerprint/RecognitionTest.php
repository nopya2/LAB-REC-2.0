<?php

declare(strict_types=1);

namespace App\Tests\Fingerprint;

use App\Demo\BarSimulator;
use App\Demo\Rng;
use App\Demo\SongSynth;
use App\Fingerprint\FingerprintConfig;
use App\Fingerprint\Fingerprinter;
use App\Fingerprint\InMemoryIndex;
use App\Fingerprint\OffsetVoter;
use App\Reconnaissance\MatchDecider;
use App\Reconnaissance\Seuils;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * PREUVE de l'algorithme : un extrait de 10 s, capté « comme dans un maquis »
 * (réverbération, enceinte et micro bas de gamme, brouhaha de 8 voix + bruit rose,
 * gain aléatoire, quantification 16 bits), est reconnu parmi le catalogue, à la
 * bonne position — et un morceau absent du catalogue n'est PAS reconnu.
 *
 * Catalogue : morceaux synthétiques volontairement très ressemblants (même
 * synthétiseur, même batterie) pour que la discrimination soit difficile.
 * Banc complet (30 titres, jusqu'à −6 dB) : bin/banc-empreinte.
 */
#[Group('lent')]
final class RecognitionTest extends TestCase
{
    private const NB_TITRES = 8;
    private const DUREE = 45.0;
    private const SR = FingerprintConfig::SAMPLE_RATE;

    private static InMemoryIndex $index;
    /** @var array<int,list<float>> */
    private static array $songs = [];

    public static function setUpBeforeClass(): void
    {
        $fp = new Fingerprinter();
        self::$index = new InMemoryIndex();
        for ($id = 1; $id <= self::NB_TITRES; ++$id) {
            self::$songs[$id] = SongSynth::song($id, self::DUREE);
            self::$index->add($id, $fp->fingerprint(self::$songs[$id]));
        }
    }

    public static function tearDownAfterClass(): void
    {
        self::$songs = [];
    }

    /** @return iterable<string,array{float}> */
    public static function niveauxDeBruit(): iterable
    {
        yield 'SNR +5 dB (musique bien plus forte que la salle)' => [5.0];
        yield 'SNR 0 dB (musique et brouhaha au même niveau)' => [0.0];
        yield 'SNR -3 dB (brouhaha plus fort que la musique)' => [-3.0];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('niveauxDeBruit')]
    public function testUnExtraitBruiteDe10SecondesEstReconnuALaBonnePosition(float $snr): void
    {
        $fp = new Fingerprinter();
        $voter = new OffsetVoter();
        $decider = new MatchDecider();
        $rng = new Rng((int) (1000 + $snr * 10));
        $lignes = [];
        $reconnus = 0;

        foreach (self::$songs as $id => $pcm) {
            // Début aléatoire, non aligné sur les trames.
            $debut = (int) ((3 + $rng->float() * (self::DUREE - 15)) * self::SR);
            $extrait = BarSimulator::record(array_slice($pcm, $debut, 10 * self::SR), $snr, $rng);
            $hashes = $fp->fingerprint($extrait);
            $decision = $decider->decider($voter->rank(self::$index->votes($hashes), count($hashes)), new Seuils());

            $ok = $decision->estReconnu() && $decision->retenu->oeuvreId === $id;
            $reconnus += $ok ? 1 : 0;
            $lignes[] = sprintf('  titre %d : %s, score %d (2e : %d), confiance %.2f, position %.2f s (vraie : %.2f s)',
                $id, $ok ? 'RECONNU' : 'raté   ', $decision->score, $decision->scoreSecond, $decision->confiance,
                $decision->retenu?->offsetSeconds() ?? -1, $debut / self::SR);

            if ($ok) {
                self::assertEqualsWithDelta($debut / self::SR, $decision->retenu->offsetSeconds(), 0.15, "Position de l'extrait du titre $id");
            }
        }
        fwrite(STDERR, sprintf("\nExtraits de 10 s à SNR %+.0f dB : %d/%d reconnus\n%s\n", $snr, $reconnus, count(self::$songs), implode("\n", $lignes)));

        // Avec les seuils par défaut : tout à 0 dB et plus ; au plus un raté à −3 dB
        // (rattrapé en pratique par les fenêtres suivantes, toutes les 6 s).
        self::assertGreaterThanOrEqual($snr >= 0 ? count(self::$songs) : count(self::$songs) - 1, $reconnus);
    }

    public function testUnMorceauAbsentDuCatalogueNEstPasReconnu(): void
    {
        $fp = new Fingerprinter();
        $voter = new OffsetVoter();
        $decider = new MatchDecider();
        $rng = new Rng(77);
        $scores = [];
        for ($seed = 5001; $seed < 5001 + 8; ++$seed) {
            $extrait = BarSimulator::record(array_slice(SongSynth::song($seed, 20), 5 * self::SR, 10 * self::SR), 5.0, $rng);
            $hashes = $fp->fingerprint($extrait);
            $decision = $decider->decider($voter->rank(self::$index->votes($hashes), count($hashes)), new Seuils());
            $scores[] = $decision->score.'/'.$decision->scoreSecond;
            self::assertFalse($decision->estReconnu(), "Faux positif pour le morceau inconnu $seed ({$decision->motif})");
        }
        fwrite(STDERR, "\nMorceaux hors catalogue, score/2e : ".implode(' ', $scores)." → aucun reconnu\n");
    }

    public function testLeBrouhahaSeulNEstPasReconnu(): void
    {
        $bruit = BarSimulator::crowd(10 * self::SR, new Rng(5));
        $rms = sqrt(BarSimulator::power($bruit));
        $bruit = array_map(static fn (float $v) => $v / $rms * 0.2, $bruit);
        $hashes = (new Fingerprinter())->fingerprint($bruit);
        $decision = (new MatchDecider())->decider((new OffsetVoter())->rank(self::$index->votes($hashes), count($hashes)), new Seuils());

        self::assertFalse($decision->estReconnu());
        self::assertLessThan(10, $decision->score);
    }

    public function testLeSilenceNeProduitAucuneEmpreinte(): void
    {
        self::assertSame([], (new Fingerprinter())->fingerprint(array_fill(0, 12 * self::SR, 0.0)));
    }
}
