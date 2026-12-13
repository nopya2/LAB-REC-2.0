<?php

declare(strict_types=1);

namespace App\Tests\Reconnaissance;

use App\Fingerprint\MatchCandidate;
use App\Reconnaissance\MatchDecider;
use App\Reconnaissance\Seuils;
use PHPUnit\Framework\TestCase;

final class MatchDeciderTest extends TestCase
{
    private function c(int $id, int $score): MatchCandidate
    {
        return new MatchCandidate($id, $score, 100, $score / 2000);
    }

    public function testReconnaitUnPicNetAuDessusDuSeuil(): void
    {
        $d = (new MatchDecider())->decider([$this->c(1, 60), $this->c(2, 8)], new Seuils(15, 2.0));

        self::assertTrue($d->estReconnu());
        self::assertSame(1, $d->retenu->oeuvreId);
        self::assertGreaterThan(0.8, $d->confiance);
    }

    public function testRefuseUnScoreSousLeSeuil(): void
    {
        $d = (new MatchDecider())->decider([$this->c(1, 14)], new Seuils(15, 2.0));

        self::assertFalse($d->estReconnu());
        self::assertStringContainsString('14 < 15', $d->motif);
    }

    public function testRefuseUnResultatAmbigu(): void
    {
        // Typique d'un morceau hors catalogue qui ressemble à deux titres indexés.
        $d = (new MatchDecider())->decider([$this->c(1, 23), $this->c(2, 12)], new Seuils(15, 2.0));

        self::assertFalse($d->estReconnu());
        self::assertStringStartsWith('ambigu', $d->motif);
    }

    public function testLeSeuilEstReglable(): void
    {
        $candidats = [$this->c(1, 20), $this->c(2, 5)];
        self::assertTrue((new MatchDecider())->decider($candidats, new Seuils(15, 2.0))->estReconnu());
        self::assertFalse((new MatchDecider())->decider($candidats, new Seuils(25, 2.0))->estReconnu());
        self::assertFalse((new MatchDecider())->decider($candidats, new Seuils(15, 5.0))->estReconnu());
    }

    public function testLaConfianceCroitAvecLeScoreEtLaNettete(): void
    {
        $s = new Seuils(15, 2.0);
        $faible = (new MatchDecider())->decider([$this->c(1, 16), $this->c(2, 7)], $s)->confiance;
        $fort = (new MatchDecider())->decider([$this->c(1, 80), $this->c(2, 7)], $s)->confiance;
        $seul = (new MatchDecider())->decider([$this->c(1, 80)], $s)->confiance;

        self::assertLessThan($fort, $faible);
        self::assertLessThan($seul, $fort);
        self::assertLessThanOrEqual(1.0, $seul);
    }

    public function testAucunCandidat(): void
    {
        $d = (new MatchDecider())->decider([], new Seuils());
        self::assertFalse($d->estReconnu());
        self::assertSame(0.0, $d->confiance);
    }
}
