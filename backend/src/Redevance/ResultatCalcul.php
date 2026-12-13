<?php

declare(strict_types=1);

namespace App\Redevance;

use App\Entity\BaremeVersion;

/**
 * Résultat d'un calcul de redevance : montants en centimes et détail ligne par ligne.
 * La somme des lignes est toujours égale au total (une ligne « Arrondi au franc » absorbe l'écart).
 */
final class ResultatCalcul
{
    /**
     * @param list<array{libelle:string,detail:string,montant:int}> $lignes    montants en centimes
     * @param array<string, mixed>                                  $lieu      caractéristiques du lieu utilisées
     * @param list<string>                                          $avertissements
     */
    public function __construct(
        public readonly BaremeVersion $version,
        public readonly Periode $periode,
        public readonly int $nbDiffusions,
        public readonly array $lignes,
        public readonly int $baseCentimes,
        public readonly float $coefficientPct,
        public readonly int $totalCentimes,
        public readonly array $lieu,
        public readonly array $avertissements = [],
    ) {
    }

    public function devise(): string
    {
        return $this->version->getDevise();
    }

    /** @return list<array{libelle:string,detail:string,montant:float}> lignes en unités de la devise (stockées sur l'avis) */
    public function detail(): array
    {
        return array_map(static fn (array $l) => [
            'libelle' => $l['libelle'],
            'detail' => $l['detail'],
            'montant' => Argent::enUnites($l['montant']) ?? 0.0,
        ], $this->lignes);
    }

    /** @return array<string, mixed> représentation JSON (simulateur, application Android) */
    public function versTableau(): array
    {
        return [
            'bareme' => ['id' => $this->version->getBareme()->getId(), 'code' => $this->version->getBareme()->getCode(), 'nom' => $this->version->getBareme()->getNom()],
            'version' => ['id' => $this->version->getId(), 'numero' => $this->version->getNumero(), 'libelle' => $this->version->getLibelle(), 'modeCalcul' => $this->version->getModeCalcul()],
            'periode' => ['code' => $this->periode->code(), 'libelle' => $this->periode->libelle(), 'periodicite' => $this->periode->periodicite, 'debut' => $this->periode->debut->format('Y-m-d'), 'fin' => $this->periode->fin->format('Y-m-d')],
            'nbDiffusions' => $this->nbDiffusions,
            'base' => Argent::enUnites($this->baseCentimes),
            'coefficientPct' => round($this->coefficientPct, 2),
            'total' => Argent::enUnites($this->totalCentimes),
            'devise' => $this->devise(),
            'detail' => $this->detail(),
            'lieu' => $this->lieu,
            'avertissements' => $this->avertissements,
        ];
    }
}
