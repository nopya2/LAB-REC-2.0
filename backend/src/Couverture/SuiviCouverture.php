<?php

declare(strict_types=1);

namespace App\Couverture;

use Doctrine\DBAL\Connection;

/**
 * Note les minutes pendant lesquelles un lieu a été écouté (table couverture, un masque de 60 bits par heure).
 *
 * Deux sources se complètent :
 *  - le signal de vie, chaque minute, tant que le téléphone a du réseau (y compris dans le silence) ;
 *  - les fenêtres d'empreintes, envoyées aussi après une coupure réseau (file hors ligne), qui couvrent
 *    les périodes où la musique jouait sans réseau.
 */
final class SuiviCouverture
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** Marque toutes les minutes qui chevauchent [de, a]. */
    public function marquer(int $lieuId, \DateTimeImmutable $de, \DateTimeImmutable $a): void
    {
        $debut = intdiv($de->getTimestamp(), 60);
        $fin = intdiv($a->getTimestamp(), 60);
        if ($fin < $debut) {
            [$debut, $fin] = [$fin, $debut];
        }
        // Garde-fou : une période aberrante (horloge fausse) ne marque pas plus de 3 h d'un coup.
        $debut = max($debut, $fin - 180);

        $masques = [];
        for ($m = $debut; $m <= $fin; ++$m) {
            $heure = intdiv($m, 60) * 3600;
            $masques[$heure] = ($masques[$heure] ?? 0) | (1 << ($m % 60));
        }
        foreach ($masques as $heure => $masque) {
            $this->db->executeStatement(
                'INSERT INTO couverture (lieu_id, heure, minutes) VALUES (:l, :h, :m)
                 ON CONFLICT (lieu_id, heure) DO UPDATE SET minutes = couverture.minutes | EXCLUDED.minutes',
                ['l' => $lieuId, 'h' => gmdate('Y-m-d H:i:s', $heure), 'm' => $masque],
            );
        }
    }
}
