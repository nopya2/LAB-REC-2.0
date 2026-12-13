<?php

declare(strict_types=1);

namespace App\Tests\Redevance;

use App\Entity\Bareme;
use App\Entity\BaremeVersion;
use App\Entity\CoefficientBareme;
use App\Entity\TrancheBareme;
use App\Redevance\Argent;
use App\Redevance\GestionAvis;
use App\Redevance\Periode;
use App\Redevance\RedevanceCalculator;
use PHPUnit\Framework\TestCase;

final class RedevanceCalculatorTest extends TestCase
{
    private RedevanceCalculator $calc;
    private Periode $novembre;

    protected function setUp(): void
    {
        $this->calc = new RedevanceCalculator();
        $this->novembre = Periode::depuisCode('2026-11');
    }

    public function testForfait(): void
    {
        $v = $this->version(BaremeVersion::FORFAIT)->definirMontants(Argent::versCentimes(120000), null, null, null);
        $r = $this->calc->calculer($v, $this->lieu(), 999, $this->novembre);
        self::assertSame(12000000, $r->totalCentimes);
        self::assertSame(12000000, $r->baseCentimes);
        self::assertCount(1, $r->lignes);
        self::assertSame('Forfait mensuel', $r->lignes[0]['libelle']);
    }

    public function testCriteresTranchesDeSurfaceEtCoefficientDeZone(): void
    {
        $v = $this->version(BaremeVersion::CRITERES);
        foreach ([[null, 30, 10000], [31, 80, 20000], [81, 150, 35000], [151, null, 50000]] as [$min, $max, $m]) {
            $v->ajouterTranche((new TrancheBareme($v, TrancheBareme::SURFACE))->definir($min, $max, null, Argent::versCentimes($m), null));
        }
        $v->ajouterTranche((new TrancheBareme($v, TrancheBareme::CATEGORIE))->definir(null, null, 'A', Argent::versCentimes(5000), null));
        $v->ajouterTranche((new TrancheBareme($v, TrancheBareme::ZONE))->definir(null, null, 'Louis', null, 1.2));

        // 95 m², catégorie A, quartier Louis : (35 000 + 5 000) × 1,2 = 48 000.
        $r = $this->calc->calculer($v, $this->lieu(['surfaceM2' => 95, 'categorie' => 'A', 'quartier' => 'louis']), 0, $this->novembre);
        self::assertSame(4800000, $r->totalCentimes);
        self::assertSame(['Surface', 'Catégorie', 'Coefficient Zone'], array_column($r->lignes, 'libelle'));
        self::assertSame(800000, $r->lignes[2]['montant']);
        self::assertSame($r->totalCentimes, array_sum(array_column($r->lignes, 'montant')), 'les lignes somment au total');

        // Bornes incluses : 30 m² → 1re tranche ; ailleurs, pas de coefficient de zone ; la zone peut désigner la ville.
        self::assertSame(1000000, $this->calc->calculer($v, $this->lieu(['surfaceM2' => 30, 'quartier' => 'Glass']), 0, $this->novembre)->totalCentimes);
        self::assertSame(1200000, $this->calc->calculer($v, $this->lieu(['surfaceM2' => 30, 'quartier' => null, 'ville' => 'Louis']), 0, $this->novembre)->totalCentimes);
    }

    public function testCriteresSansValeurAvertit(): void
    {
        $v = $this->version(BaremeVersion::CRITERES);
        $v->ajouterTranche((new TrancheBareme($v, TrancheBareme::SURFACE))->definir(0, 50, null, Argent::versCentimes(10000), null));
        $r = $this->calc->calculer($v, $this->lieu(['surfaceM2' => null]), 0, $this->novembre);
        self::assertSame(0, $r->totalCentimes);
        self::assertCount(1, $r->avertissements);
        $r = $this->calc->calculer($v, $this->lieu(['surfaceM2' => 70]), 0, $this->novembre);
        self::assertStringContainsString('70', $r->avertissements[0]);
    }

    public function testALaDiffusion(): void
    {
        $v = $this->version(BaremeVersion::DIFFUSION)->definirMontants(null, Argent::versCentimes('47.5'), null, null);
        $r = $this->calc->calculer($v, $this->lieu(), 13, $this->novembre);
        // 13 × 47,50 = 617,50 → 618 F (arrondi au franc, demi vers le haut)
        self::assertSame(61750, $r->baseCentimes);
        self::assertSame(61800, $r->totalCentimes);
        self::assertSame('Arrondi au franc', $r->lignes[\count($r->lignes) - 1]['libelle']);
        self::assertSame(50, $r->lignes[\count($r->lignes) - 1]['montant']);
    }

    public function testMixte(): void
    {
        $v = $this->version(BaremeVersion::MIXTE)->definirMontants(null, Argent::versCentimes(100), Argent::versCentimes(15000), 150);
        self::assertSame(1500000, $this->calc->calculer($v, $this->lieu(), 120, $this->novembre)->totalCentimes, 'sous le seuil : forfait minimum');
        self::assertSame(1500000, $this->calc->calculer($v, $this->lieu(), 150, $this->novembre)->totalCentimes);
        self::assertSame(2110000, $this->calc->calculer($v, $this->lieu(), 211, $this->novembre)->totalCentimes, '15 000 + 61 × 100');
    }

    public function testCoefficientsAdditifsEtConditions(): void
    {
        $v = $this->version(BaremeVersion::FORFAIT)->definirMontants(Argent::versCentimes(20000), null, null, null);
        $v->ajouterCoefficient(new CoefficientBareme($v, 'Live', CoefficientBareme::MAJORATION, 25, 'musique_live'));
        $v->ajouterCoefficient(new CoefficientBareme($v, 'Nuit', CoefficientBareme::MAJORATION, 20, 'ouverture_nuit'));
        $v->ajouterCoefficient(new CoefficientBareme($v, 'Saisonnier', CoefficientBareme::REDUCTION, 30, 'saisonnier'));
        $v->ajouterCoefficient(new CoefficientBareme($v, 'Petite surface', CoefficientBareme::REDUCTION, 10, 'surface_max', 40));

        // Additifs : 20 000 × (1 + 0,25 + 0,20 − 0,30) = 23 000 (et non 20 000 × 1,25 × 1,2 × 0,7 = 21 000).
        $r = $this->calc->calculer($v, $this->lieu(['musiqueLive' => true, 'ouvertureNuit' => true, 'saisonnier' => true, 'surfaceM2' => 60]), 0, $this->novembre);
        self::assertSame(2300000, $r->totalCentimes);
        self::assertEqualsWithDelta(15.0, $r->coefficientPct, 1e-9);

        // Petite surface (≤ 40 m², borne incluse) : −10 %.
        self::assertSame(1800000, $this->calc->calculer($v, $this->lieu(['surfaceM2' => 40]), 0, $this->novembre)->totalCentimes);
        self::assertSame(2000000, $this->calc->calculer($v, $this->lieu(['surfaceM2' => null]), 0, $this->novembre)->totalCentimes);
    }

    public function testJamaisNegatif(): void
    {
        $v = $this->version(BaremeVersion::FORFAIT)->definirMontants(Argent::versCentimes(10000), null, null, null);
        $v->ajouterCoefficient(new CoefficientBareme($v, 'A', CoefficientBareme::REDUCTION, 80, 'saisonnier'));
        $v->ajouterCoefficient(new CoefficientBareme($v, 'B', CoefficientBareme::REDUCTION, 50, 'surface_max', 100));
        $r = $this->calc->calculer($v, $this->lieu(['saisonnier' => true, 'surfaceM2' => 20]), 0, $this->novembre);
        self::assertSame(0, $r->totalCentimes);
        self::assertSame(0, array_sum(array_column($r->lignes, 'montant')));
        self::assertSame('Plancher', $r->lignes[\count($r->lignes) - 1]['libelle']);
    }

    public function testArrondiDuTotalAuFrancEtLignesAuCentime(): void
    {
        // 333,33 F + 12,5 % = 374,99625 → ligne 41,67 (centime) → 374,99... total 375 F.
        $v = $this->version(BaremeVersion::FORFAIT)->definirMontants(33333, null, null, null);
        $v->ajouterCoefficient(new CoefficientBareme($v, 'Live', CoefficientBareme::MAJORATION, 12.5, 'musique_live'));
        $r = $this->calc->calculer($v, $this->lieu(['musiqueLive' => true]), 0, $this->novembre);
        self::assertSame(4167, $r->lignes[1]['montant']);
        self::assertSame(37500, $r->totalCentimes);
        self::assertSame(37500, array_sum(array_column($r->lignes, 'montant')));
    }

    public function testMoisDeRetardEntames(): void
    {
        $e = Periode::jour('2026-10-05');
        self::assertSame(0, GestionAvis::moisEntames($e, Periode::jour('2026-10-05')));
        self::assertSame(1, GestionAvis::moisEntames($e, Periode::jour('2026-10-06')));
        self::assertSame(1, GestionAvis::moisEntames($e, Periode::jour('2026-11-05')));
        self::assertSame(2, GestionAvis::moisEntames($e, Periode::jour('2026-11-06')));
        self::assertSame(3, GestionAvis::moisEntames($e, Periode::jour('2026-12-11')));
    }

    private function version(string $mode): BaremeVersion
    {
        return (new BaremeVersion((new Bareme())->setCode('TEST')->setNom('Test'), 1, Periode::jour('2026-01-01')))
            ->setModeCalcul($mode)->setPeriodicite(Periode::MENSUELLE)->setTypesEtablissement(['bar']);
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array<string, mixed>
     */
    private function lieu(array $c = []): array
    {
        return $c + ['nom' => 'Bar test', 'type' => 'bar', 'ville' => 'Libreville', 'quartier' => 'Glass', 'categorie' => null, 'surfaceM2' => null,
            'nbPlaces' => null, 'musiqueLive' => false, 'soirees' => false, 'ouvertureNuit' => false, 'saisonnier' => false];
    }
}
