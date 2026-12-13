<?php

declare(strict_types=1);

namespace App\Redevance;

/**
 * Montants en entiers : centimes de la devise (100 centimes = 1 XAF). Aucun flottant n'est stocké.
 *
 * Règles d'arrondi du module :
 *  - chaque ligne de calcul est arrondie au centime (demi vers le haut) ;
 *  - le total d'un avis est arrondi au franc (demi vers le haut) ;
 *  - les partages (répartition) se font au franc par la méthode du plus fort reste : la somme des parts
 *    retombe exactement sur le total.
 */
final class Argent
{
    public const CENTIMES = 100;

    /** 15000 ou "15000.50" (unités de la devise) → centimes. */
    public static function versCentimes(int|float|string|null $unites): ?int
    {
        if ($unites === null || $unites === '') {
            return null;
        }

        return (int) round((float) $unites * self::CENTIMES, 0, \PHP_ROUND_HALF_UP);
    }

    public static function enUnites(?int $centimes): ?float
    {
        return $centimes === null ? null : $centimes / self::CENTIMES;
    }

    /** Arrondi au franc le plus proche, demi vers le haut (12 350 centimes → 12 400). */
    public static function arrondiUnite(int $centimes): int
    {
        return (int) round($centimes / self::CENTIMES, 0, \PHP_ROUND_HALF_UP) * self::CENTIMES;
    }

    /** Produit d'un montant par un facteur, arrondi au centime. */
    public static function multiplier(int $centimes, float $facteur): int
    {
        return (int) round($centimes * $facteur, 0, \PHP_ROUND_HALF_UP);
    }

    /** « 15 000 XAF » (espaces fines insécables entre les milliers, décimales seulement si nécessaires). */
    public static function format(int $centimes, string $devise = 'XAF'): string
    {
        $decimales = $centimes % self::CENTIMES === 0 ? 0 : 2;

        return number_format($centimes / self::CENTIMES, $decimales, ',', "\u{202F}").' '.$devise;
    }

    /**
     * Partage un total entre des bénéficiaires au prorata de leurs poids, au franc près, par la méthode
     * du plus fort reste. Le reliquat inférieur au franc (s'il y en a) va au plus gros poids.
     *
     * @template K of array-key
     *
     * @param array<K, int|float> $poids
     *
     * @return array<K, int> centimes par bénéficiaire (somme = $totalCentimes)
     */
    public static function repartir(int $totalCentimes, array $poids, int $unite = self::CENTIMES): array
    {
        $poids = array_filter($poids, static fn ($p) => $p > 0);
        if ($poids === []) {
            return [];
        }
        $somme = array_sum($poids);
        $unites = intdiv($totalCentimes, $unite);
        $reliquat = $totalCentimes - $unites * $unite;

        $parts = [];
        $restes = [];
        $attribuees = 0;
        foreach ($poids as $cle => $p) {
            $exact = $unites * $p / $somme;
            $parts[$cle] = (int) floor($exact);
            $restes[$cle] = $exact - $parts[$cle];
            $attribuees += $parts[$cle];
        }
        // Les unités restantes vont aux plus forts restes (à égalité : le plus gros poids, puis l'ordre d'origine).
        $ordre = array_keys($restes);
        usort($ordre, static fn ($a, $b) => [$restes[$b], $poids[$b]] <=> [$restes[$a], $poids[$a]]);
        for ($i = 0; $i < $unites - $attribuees; ++$i) {
            ++$parts[$ordre[$i]];
        }

        $resultat = array_map(static fn (int $n) => $n * $unite, $parts);
        if ($reliquat !== 0) {
            $max = array_keys($poids, max($poids), true)[0];
            $resultat[$max] += $reliquat;
        }

        return $resultat;
    }
}
