<?php

declare(strict_types=1);

namespace App\Redevance;

use App\Reglages\Reglages;
use App\Statistiques\Fuseau;
use Doctrine\DBAL\Connection;

/**
 * Diffusions comptées sur une période de facturation (dates locales du pays d'exploitation) :
 * seules celles qui ont au moins « comptage.detections_min » détections, datées par leur début.
 */
final class CompteurDiffusions
{
    public function __construct(
        private readonly Connection $db,
        private readonly Reglages $reglages,
        private readonly Fuseau $fuseau,
    ) {
    }

    public function pourLieu(int $lieuId, Periode $p): int
    {
        [$where, $params] = $this->filtre($p);
        $params['lieu'] = $lieuId;

        return (int) $this->db->fetchOne("SELECT COUNT(*) FROM diffusion d WHERE $where AND d.lieu_id = :lieu", $params);
    }

    /** @return array<int, int> oeuvreId → diffusions, dans le lieu */
    public function parOeuvrePourLieu(int $lieuId, Periode $p): array
    {
        [$where, $params] = $this->filtre($p);
        $params['lieu'] = $lieuId;

        return $this->grouper("SELECT d.oeuvre_id AS k, COUNT(*) AS n FROM diffusion d WHERE $where AND d.lieu_id = :lieu GROUP BY d.oeuvre_id ORDER BY d.oeuvre_id", $params);
    }

    /** @return array<int, int> oeuvreId → diffusions, tous lieux confondus (pot commun) */
    public function parOeuvreGlobal(Periode $p): array
    {
        [$where, $params] = $this->filtre($p);

        return $this->grouper("SELECT d.oeuvre_id AS k, COUNT(*) AS n FROM diffusion d WHERE $where GROUP BY d.oeuvre_id ORDER BY d.oeuvre_id", $params);
    }

    /** @return array<int, int> lieuId → diffusions */
    public function parLieu(Periode $p): array
    {
        [$where, $params] = $this->filtre($p);

        return $this->grouper("SELECT d.lieu_id AS k, COUNT(*) AS n FROM diffusion d WHERE $where GROUP BY d.lieu_id ORDER BY d.lieu_id", $params);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<int, int>
     */
    private function grouper(string $sql, array $params): array
    {
        $r = [];
        foreach ($this->db->fetchAllAssociative($sql, $params) as $ligne) {
            $r[(int) $ligne['k']] = (int) $ligne['n'];
        }

        return $r;
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function filtre(Periode $p): array
    {
        return ['d.nb_detections >= :minDet AND d.debut >= :du AND d.debut < :au', [
            'minDet' => $this->reglages->detectionsMin(),
            'du' => $p->debutUtc($this->fuseau->tz)->format('Y-m-d H:i:s'),
            'au' => $p->finExclueUtc($this->fuseau->tz)->format('Y-m-d H:i:s'),
        ]];
    }
}
