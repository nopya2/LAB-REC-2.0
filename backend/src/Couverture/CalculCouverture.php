<?php

declare(strict_types=1);

namespace App\Couverture;

use App\Entity\Lieu;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Indicateur « heures couvertes / heures d'ouverture » par lieu, sur une période.
 *
 * Minutes d'ouverture : d'après les horaires du lieu. Minutes couvertes pendant l'ouverture : minutes notées
 * dans la table couverture qui tombent dans une plage d'ouverture. Les minutes écoutées hors horaires sont
 * données à part (horaires à corriger, ou téléphone laissé allumé).
 */
final class CalculCouverture
{
    public function __construct(private readonly Connection $db, private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function calculer(\DateTimeImmutable $debut, \DateTimeImmutable $fin, \DateTimeZone $tz, ?int $lieuId = null): array
    {
        $qb = $this->em->getRepository(Lieu::class)->createQueryBuilder('l')->orderBy('l.nom');
        if ($lieuId !== null) {
            $qb->where('l.id = :id')->setParameter('id', $lieuId);
        } else {
            $qb->where('l.actif = true');
        }
        /** @var list<Lieu> $lieux */
        $lieux = $qb->getQuery()->getResult();
        if ($lieux === []) {
            return [];
        }

        $lignes = $this->db->fetchAllAssociative(
            'SELECT lieu_id, heure, minutes FROM couverture WHERE heure >= :de AND heure < :a'.($lieuId !== null ? ' AND lieu_id = :l' : ''),
            ['de' => gmdate('Y-m-d H:00:00', $debut->getTimestamp()), 'a' => gmdate('Y-m-d H:i:s', $fin->getTimestamp())] + ($lieuId !== null ? ['l' => $lieuId] : []),
        );
        $parLieu = [];
        foreach ($lignes as $l) {
            $parLieu[(int) $l['lieu_id']][] = [strtotime($l['heure'].' UTC'), (int) $l['minutes']];
        }

        $d0 = $debut->getTimestamp();
        $f0 = $fin->getTimestamp();
        $resultat = [];
        foreach ($lieux as $lieu) {
            $horaires = $lieu->getHoraires();
            $jours = [];
            $cle = static function (int $t) use ($tz, &$jours): string {
                $j = (new \DateTimeImmutable('@'.$t))->setTimezone($tz)->format('Y-m-d');
                $jours[$j] ??= ['jour' => $j, 'minutesOuverture' => 0, 'minutesCouvertesOuverture' => 0, 'minutesCouvertes' => 0];

                return $j;
            };

            if ($lieuId !== null) {
                // Détail d'un lieu : tous les jours de la période, même sans ouverture ni écoute.
                for ($j = $debut->setTimezone($tz)->setTime(12, 0); $j->getTimestamp() < $f0; $j = $j->modify('+1 day')) {
                    $cle($j->getTimestamp());
                }
            }

            // Minutes d'ouverture, jour par jour.
            $ouvert = [];
            foreach ($horaires !== null ? Horaires::plages($horaires, $debut, $fin, $tz) : [] as [$s, $e]) {
                for ($t = intdiv($s + 59, 60) * 60; $t < $e; $t += 60) {
                    if (!isset($ouvert[$t])) {
                        $ouvert[$t] = true;
                        ++$jours[$cle($t)]['minutesOuverture'];
                    }
                }
            }

            // Minutes écoutées.
            foreach ($parLieu[$lieu->getId()] ?? [] as [$heure, $masque]) {
                for ($m = 0; $m < 60; ++$m) {
                    if (($masque >> $m & 1) === 0) {
                        continue;
                    }
                    $t = $heure + 60 * $m;
                    if ($t < $d0 || $t >= $f0) {
                        continue;
                    }
                    $j = $cle($t);
                    ++$jours[$j]['minutesCouvertes'];
                    if (isset($ouvert[$t])) {
                        ++$jours[$j]['minutesCouvertesOuverture'];
                    }
                }
            }
            ksort($jours);
            $ouverture = array_sum(array_column($jours, 'minutesOuverture'));
            $couvertesOuverture = array_sum(array_column($jours, 'minutesCouvertesOuverture'));
            $couvertes = array_sum(array_column($jours, 'minutesCouvertes'));

            $ligne = [
                'lieu' => ['id' => $lieu->getId(), 'nom' => $lieu->getNom(), 'type' => $lieu->getType(), 'ville' => $lieu->getVille()],
                'horairesDefinis' => $horaires !== null,
                'minutesOuverture' => $ouverture,
                'minutesCouvertesOuverture' => $couvertesOuverture,
                'minutesCouvertes' => $couvertes,
                'minutesHorsHoraires' => $horaires !== null ? $couvertes - $couvertesOuverture : null,
                'taux' => $ouverture > 0 ? round($couvertesOuverture / $ouverture, 4) : null,
            ];
            if ($lieuId !== null) {
                $ligne['jours'] = array_values($jours);
            }
            $resultat[] = $ligne;
        }

        return $resultat;
    }
}
