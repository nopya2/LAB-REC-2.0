<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Empreinte;
use App\Entity\Oeuvre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Empreinte> */
class EmpreinteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Empreinte::class);
    }

    public function supprimerPourOeuvre(int $oeuvreId): void
    {
        $this->conn()->executeStatement('DELETE FROM empreinte WHERE oeuvre_id = ?', [$oeuvreId]);
    }

    /**
     * Insertion en masse : COPY si le pilote pdo_pgsql le permet (≈ 50 000 lignes/s),
     * sinon INSERT multi-lignes.
     *
     * @param list<array{0:int,1:int}> $hashes [hash, trame]
     */
    public function insererEnMasse(Oeuvre $oeuvre, array $hashes): void
    {
        $id = (int) $oeuvre->getId();
        $conn = $this->conn();
        $pdo = $conn->getNativeConnection();
        if ($pdo instanceof \PDO && method_exists($pdo, 'pgsqlCopyFromArray')) {
            foreach (array_chunk($hashes, 50000) as $chunk) {
                $rows = array_map(static fn (array $h) => $h[0]."\t".$h[1]."\t".$id, $chunk);
                $pdo->pgsqlCopyFromArray('empreinte', $rows, "\t", '\\\\N', 'hash,decalage,oeuvre_id');
            }

            return;
        }
        foreach (array_chunk($hashes, 1000) as $chunk) {
            $values = implode(',', array_map(static fn (array $h) => sprintf('(%d,%d,%d)', $h[0], $h[1], $id), $chunk));
            $conn->executeStatement('INSERT INTO empreinte (hash, decalage, oeuvre_id) VALUES '.$values);
        }
    }

    /**
     * Le vote, agrégé en SQL : pour chaque (oeuvre, Δ = trame_ref − trame_extrait),
     * le nombre de valeurs de hash DISTINCTES communes. Compter les valeurs distinctes
     * (et non les occurrences) neutralise les motifs répétitifs — une boucle de batterie
     * identique dans deux morceaux au même tempo produirait sinon un faux alignement.
     * Seuls les couples les plus votés remontent.
     *
     * @param list<int> $hashes
     * @param list<int> $offsets
     *
     * @return list<array{0:int,1:int,2:int}> [idOeuvre, Δ, nombre]
     */
    public function votes(array $hashes, array $offsets, int $limit = 400): array
    {
        if ($hashes === []) {
            return [];
        }
        $sql = <<<'SQL'
            SELECT e.oeuvre_id, e.decalage - q.t AS delta, COUNT(DISTINCT q.h) AS n
            FROM unnest(CAST(:h AS int[]), CAST(:t AS int[])) AS q(h, t)
            JOIN empreinte e ON e.hash = q.h
            GROUP BY e.oeuvre_id, delta
            HAVING COUNT(DISTINCT q.h) >= 2
            ORDER BY n DESC
            LIMIT :lim
            SQL;
        $rows = $this->conn()->fetchAllNumeric($sql, [
            'h' => '{'.implode(',', array_map('intval', $hashes)).'}',
            't' => '{'.implode(',', array_map('intval', $offsets)).'}',
            'lim' => $limit,
        ]);

        return array_map(static fn (array $r) => [(int) $r[0], (int) $r[1], (int) $r[2]], $rows);
    }

    /** @return array<int,int> idOeuvre => nombre d'empreintes */
    public function compterParOeuvre(): array
    {
        $rows = $this->conn()->fetchAllKeyValue('SELECT oeuvre_id, COUNT(*) FROM empreinte GROUP BY oeuvre_id');

        return array_map('intval', $rows);
    }

    private function conn(): Connection
    {
        return $this->getEntityManager()->getConnection();
    }
}
