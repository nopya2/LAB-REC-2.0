<?php

declare(strict_types=1);

namespace App\Couverture;

/**
 * Heures d'ouverture d'un lieu : par jour ISO (1 = lundi … 7 = dimanche), une liste de plages
 * [« HH:MM », « HH:MM »]. Une fin plus tôt que le début passe minuit (18:00 → 02:00 finit le lendemain) ;
 * « 00:00 » en fin vaut minuit.
 */
final class Horaires
{
    /**
     * Valide et normalise ; lève InvalidArgumentException avec un message en français.
     *
     * @return array<string, list<array{0: string, 1: string}>>|null
     */
    public static function normaliser(mixed $horaires): ?array
    {
        if ($horaires === null || $horaires === []) {
            return null;
        }
        if (!\is_array($horaires)) {
            throw new \InvalidArgumentException('Horaires : objet attendu (jour → plages).');
        }
        $resultat = [];
        foreach ($horaires as $jour => $plages) {
            $j = (int) $jour;
            if ($j < 1 || $j > 7 || (string) $j !== (string) $jour) {
                throw new \InvalidArgumentException("Horaires : jour « $jour » invalide (1 = lundi … 7 = dimanche).");
            }
            if (!\is_array($plages)) {
                throw new \InvalidArgumentException('Horaires : liste de plages attendue.');
            }
            $liste = [];
            foreach ($plages as $p) {
                if (!\is_array($p) || \count($p) !== 2 || !self::heure($p[0] ?? null) || !self::heure($p[1] ?? null)) {
                    throw new \InvalidArgumentException('Horaires : chaque plage est [« HH:MM », « HH:MM »].');
                }
                if ($p[0] === $p[1]) {
                    throw new \InvalidArgumentException('Horaires : une plage ne peut pas commencer et finir à la même heure.');
                }
                $liste[] = [$p[0], $p[1]];
            }
            if (\count($liste) > 4) {
                throw new \InvalidArgumentException('Horaires : 4 plages au plus par jour.');
            }
            $resultat[(string) $j] = $liste;
        }
        ksort($resultat);

        return $resultat;
    }

    /**
     * Plages d'ouverture [début, fin) en secondes epoch qui touchent la période [debut, fin), dans le fuseau donné.
     *
     * @param array<string, list<array{0: string, 1: string}>> $horaires
     *
     * @return list<array{0: int, 1: int}>
     */
    public static function plages(array $horaires, \DateTimeImmutable $debut, \DateTimeImmutable $fin, \DateTimeZone $tz): array
    {
        $plages = [];
        // La veille aussi : une plage de nuit commencée la veille déborde sur le premier jour.
        $jour = $debut->setTimezone($tz)->setTime(0, 0)->modify('-1 day');
        while ($jour < $fin) {
            foreach ($horaires[$jour->format('N')] ?? [] as [$de, $a]) {
                $d = self::a($jour, $de);
                $f = self::a($jour, $a);
                if ($f <= $d) {
                    $f = $f->modify('+1 day');
                }
                $s = max($d->getTimestamp(), $debut->getTimestamp());
                $e = min($f->getTimestamp(), $fin->getTimestamp());
                if ($e > $s) {
                    $plages[] = [$s, $e];
                }
            }
            $jour = $jour->modify('+1 day');
        }

        return $plages;
    }

    private static function heure(mixed $v): bool
    {
        return \is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) === 1;
    }

    private static function a(\DateTimeImmutable $jour, string $hhmm): \DateTimeImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $jour->setTime($h, $m);
    }
}
