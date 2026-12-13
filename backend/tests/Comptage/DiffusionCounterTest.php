<?php

declare(strict_types=1);

namespace App\Tests\Comptage;

use App\Comptage\DiffusionCounter;
use App\Comptage\ParametresComptage;
use App\Entity\Appareil;
use App\Entity\Lieu;
use App\Entity\Oeuvre;
use PHPUnit\Framework\TestCase;

/**
 * Comptage des diffusions : le téléphone capte 12 s toutes les 6 s, donc chaque
 * instant est couvert par deux fenêtres. Une écoute complète d'un titre de 3 min
 * produit ~30 détections qui doivent donner UNE diffusion.
 */
final class DiffusionCounterTest extends TestCase
{
    private InMemoryDiffusionStore $store;
    private DiffusionCounter $compteur;
    private ParametresComptage $p;
    private Lieu $maquis;
    private Lieu $bar;
    private Oeuvre $titreA;
    private Oeuvre $titreB;
    private Appareil $tel1;
    private Appareil $tel2;
    private \DateTimeImmutable $t0;

    protected function setUp(): void
    {
        $this->store = new InMemoryDiffusionStore();
        $this->compteur = new DiffusionCounter($this->store);
        $this->p = new ParametresComptage(ecartMaxSecondes: 45, toleranceDureeSecondes: 30);
        $this->maquis = (new Lieu())->setNom('Maquis');
        $this->bar = (new Lieu())->setNom('Bar');
        $this->titreA = (new Oeuvre())->setTitre('A')->setArtiste('X')->setDureeSecondes(180.0);
        $this->titreB = (new Oeuvre())->setTitre('B')->setArtiste('Y')->setDureeSecondes(200.0);
        $this->tel1 = new Appareil('tel-1');
        $this->tel2 = new Appareil('tel-2');
        $this->t0 = new \DateTimeImmutable('2026-12-11 21:00:00', new \DateTimeZone('UTC'));
    }

    /** Détections d'un titre de $de à $a secondes (fenêtres de 12 s toutes les 6 s). */
    private function ecouter(Oeuvre $o, int $de, int $a, ?Lieu $lieu = null, ?Appareil $tel = null): void
    {
        for ($t = $de; $t + 12 <= $a; $t += 6) {
            $this->detecter($o, $t, $lieu, $tel);
        }
    }

    private function detecter(Oeuvre $o, int $t, ?Lieu $lieu = null, ?Appareil $tel = null): \App\Comptage\ResultatComptage
    {
        return $this->compteur->enregistrer($o, $lieu ?? $this->maquis, $tel ?? $this->tel1, $this->t0->modify("+$t seconds"), 12.0, 40, 0.9, $this->p);
    }

    public function testDesFenetresQuiSeChevauchentNeComptentQuUneFois(): void
    {
        $premier = $this->detecter($this->titreA, 0);
        $second = $this->detecter($this->titreA, 6);
        self::assertTrue($premier->nouvelle);
        self::assertFalse($second->nouvelle);
        self::assertSame($premier->diffusion, $second->diffusion);

        $this->ecouter($this->titreA, 12, 180);

        $d = $this->store->de($this->titreA);
        self::assertCount(1, $d);
        self::assertSame(29, $d[0]->getNbDetections());
        self::assertEquals($this->t0, $d[0]->getDebut());
        self::assertEquals($this->t0->modify('+180 seconds'), $d[0]->getFin());
        self::assertSame(180, $d[0]->getDureeSecondes());
    }

    public function testUneCoupureCourteNeCoupePasLaDiffusion(): void
    {
        // 30 s sans reconnaissance (brouhaha, passage plus calme) au milieu du titre.
        $this->ecouter($this->titreA, 0, 60);
        $this->ecouter($this->titreA, 90, 180);

        self::assertCount(1, $this->store->de($this->titreA));
    }

    public function testLeMemeTitreRejoueApresUnePauseCompteDeuxFois(): void
    {
        $this->ecouter($this->titreA, 0, 180);
        $this->ecouter($this->titreA, 180 + 120, 180 + 120 + 180);

        self::assertCount(2, $this->store->de($this->titreA));
    }

    public function testLeMemeTitreEnchaineDeuxFoisSansPauseCompteDeuxFois(): void
    {
        // Détections continues pendant 6 min pour un titre de 3 min : il a été rejoué.
        $this->ecouter($this->titreA, 0, 360);

        $d = $this->store->de($this->titreA);
        self::assertCount(2, $d);
        self::assertLessThanOrEqual(180 + 30, $d[0]->getDureeSecondes());
    }

    public function testATitreBPuisATitreACompteDeuxDiffusionsDeA(): void
    {
        $this->ecouter($this->titreA, 0, 120);
        $this->ecouter($this->titreB, 120, 320);
        $this->ecouter($this->titreA, 320, 500);

        self::assertCount(2, $this->store->de($this->titreA));
        self::assertCount(1, $this->store->de($this->titreB));
    }

    public function testUnMemeTitreDansDeuxLieuxDonneDeuxDiffusions(): void
    {
        $this->ecouter($this->titreA, 0, 180, $this->maquis);
        $this->ecouter($this->titreA, 0, 180, $this->bar, $this->tel2);

        self::assertCount(1, $this->store->de($this->titreA, $this->maquis));
        self::assertCount(1, $this->store->de($this->titreA, $this->bar));
    }

    public function testDeuxTelephonesDansLeMemeLieuNeDoublentPasLeCompte(): void
    {
        for ($t = 0; $t + 12 <= 180; $t += 6) {
            $this->detecter($this->titreA, $t, $this->maquis, $this->tel1);
            $this->detecter($this->titreA, $t + 2, $this->maquis, $this->tel2);
        }

        self::assertCount(1, $this->store->de($this->titreA));
    }

    public function testLOrdreDArriveeNImportePas(): void
    {
        // File hors ligne : les détections arrivent dans le désordre.
        $instants = range(0, 168, 6);
        mt_srand(42);
        shuffle($instants);
        foreach ($instants as $t) {
            $this->detecter($this->titreA, $t);
        }

        $d = $this->store->de($this->titreA);
        self::assertCount(1, $d, 'Les diffusions partielles doivent avoir été fusionnées.');
        self::assertSame(29, $d[0]->getNbDetections());
        self::assertEquals($this->t0, $d[0]->getDebut());
    }

    public function testUneDetectionTardiveRelieDeuxMorceauxDeDiffusion(): void
    {
        // Le réseau a perdu les fenêtres de 60 à 120 s ; elles arrivent après.
        $this->ecouter($this->titreA, 0, 60);
        $this->ecouter($this->titreA, 168, 180 + 12);
        self::assertCount(2, $this->store->de($this->titreA), '168 − 60 > 45 s : deux morceaux pour l\'instant');

        $fusions = 0;
        foreach ([60, 66, 72, 78, 84, 90, 96, 102, 108, 114, 120] as $t) {
            $fusions += $this->detecter($this->titreA, $t)->fusionnees;
        }
        $d = $this->store->de($this->titreA);
        self::assertCount(1, $d);
        self::assertSame(1, $fusions);
        self::assertSame(9 + 11 + 3, $d[0]->getNbDetections());
    }

    public function testUneFausseDetectionIsoleeResteUneDiffusionAUneDetection(): void
    {
        // Une fenêtre reconnue à tort comme B au milieu de A : B a 1 détection,
        // ce qui l'exclut des statistiques (comptage.detections_min = 2 par défaut).
        $this->ecouter($this->titreA, 0, 90);
        $this->detecter($this->titreB, 90);
        $this->ecouter($this->titreA, 96, 180);

        self::assertCount(1, $this->store->de($this->titreA));
        $b = $this->store->de($this->titreB);
        self::assertCount(1, $b);
        self::assertSame(1, $b[0]->getNbDetections());
    }

    public function testSansDureeConnueSeuleLaContinuiteCompte(): void
    {
        $inconnu = (new Oeuvre())->setTitre('Sans durée')->setArtiste('Z');
        $this->ecouter($inconnu, 0, 600);

        self::assertCount(1, $this->store->de($inconnu));
    }
}
