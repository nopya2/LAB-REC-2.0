<?php

declare(strict_types=1);

namespace App\Repository;

use App\Comptage\DiffusionStore;
use App\Entity\Diffusion;
use App\Entity\Lieu;
use App\Entity\Oeuvre;
use App\Statistiques\CriteresJournal;
use App\Statistiques\FiltreStats;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Diffusion> */
class DiffusionRepository extends ServiceEntityRepository implements DiffusionStore
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Diffusion::class);
    }

    public function verrouiller(Lieu $lieu, Oeuvre $oeuvre): void
    {
        $conn = $this->getEntityManager()->getConnection();
        if ($conn->getDatabasePlatform() instanceof PostgreSQLPlatform) {
            // Verrou consultatif levé automatiquement à la fin de la transaction.
            $conn->executeStatement('SELECT pg_advisory_xact_lock(?, ?)', [(int) $lieu->getId(), (int) $oeuvre->getId()]);
        }
    }

    public function voisines(Lieu $lieu, Oeuvre $oeuvre, \DateTimeImmutable $de, \DateTimeImmutable $a): array
    {
        /** @var list<Diffusion> */
        return $this->createQueryBuilder('d')
            ->andWhere('d.lieu = :lieu')
            ->andWhere('d.oeuvre = :oeuvre')
            ->andWhere('d.fin >= :de')
            ->andWhere('d.debut <= :a')
            ->setParameter('lieu', $lieu)
            ->setParameter('oeuvre', $oeuvre)
            ->setParameter('de', $de)
            ->setParameter('a', $a)
            ->orderBy('d.debut', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function ajouter(Diffusion $diffusion): void
    {
        $this->getEntityManager()->persist($diffusion);
    }

    public function fusionner(Diffusion $absorbee, Diffusion $cible): void
    {
        $em = $this->getEntityManager();
        $em->createQuery('UPDATE App\Entity\Detection d SET d.diffusion = :cible WHERE d.diffusion = :absorbee')
            ->setParameter('cible', $cible)
            ->setParameter('absorbee', $absorbee)
            ->execute();
        $em->remove($absorbee);
    }

    // ---------------------------------------------------------------- statistiques

    /** @return array{diffusions:int,oeuvres:int,lieux:int,dureeSecondes:int} */
    public function resume(FiltreStats $f): array
    {
        $qb = $this->filtrer($f)
            ->select('COUNT(d.id) AS diffusions, COUNT(DISTINCT IDENTITY(d.oeuvre)) AS oeuvres, COUNT(DISTINCT IDENTITY(d.lieu)) AS lieux')
            ->addSelect('COALESCE(SUM(d.dureeSecondes), 0) AS dureeSecondes');
        $r = $qb->getQuery()->getSingleResult();

        return array_map('intval', $r);
    }

    /** @return list<array{oeuvreId:int,titre:string,artiste:string,isrc:?string,diffusions:int,lieux:int,dureeSecondes:int}> */
    public function parOeuvre(FiltreStats $f, int $limite = 20): array
    {
        $rows = $this->filtrer($f)
            ->select('o.id AS oeuvreId, o.titre, o.artiste, o.isrc, COUNT(d.id) AS diffusions, COUNT(DISTINCT IDENTITY(d.lieu)) AS lieux, COALESCE(SUM(d.dureeSecondes), 0) AS dureeSecondes')
            ->join('d.oeuvre', 'o')
            ->groupBy('o.id, o.titre, o.artiste, o.isrc')
            ->orderBy('diffusions', 'DESC')
            ->addOrderBy('o.titre', 'ASC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r) => [
            'oeuvreId' => (int) $r['oeuvreId'],
            'titre' => $r['titre'],
            'artiste' => $r['artiste'],
            'isrc' => $r['isrc'],
            'diffusions' => (int) $r['diffusions'],
            'lieux' => (int) $r['lieux'],
            'dureeSecondes' => (int) $r['dureeSecondes'],
        ], $rows);
    }

    /** @return list<array{lieuId:int,nom:string,type:string,ville:?string,latitude:?float,longitude:?float,diffusions:int,oeuvres:int}> */
    public function parLieu(FiltreStats $f, int $limite = 500): array
    {
        $rows = $this->filtrer($f)
            ->select('l.id AS lieuId, l.nom, l.type, l.ville, l.latitude, l.longitude, COUNT(d.id) AS diffusions, COUNT(DISTINCT IDENTITY(d.oeuvre)) AS oeuvres')
            ->join('d.lieu', 'l')
            ->groupBy('l.id, l.nom, l.type, l.ville, l.latitude, l.longitude')
            ->orderBy('diffusions', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r) => [
            'lieuId' => (int) $r['lieuId'],
            'nom' => $r['nom'],
            'type' => $r['type'],
            'ville' => $r['ville'],
            'latitude' => $r['latitude'] !== null ? (float) $r['latitude'] : null,
            'longitude' => $r['longitude'] !== null ? (float) $r['longitude'] : null,
            'diffusions' => (int) $r['diffusions'],
            'oeuvres' => (int) $r['oeuvres'],
        ], $rows);
    }

    /**
     * Série temporelle (SQL natif : date_trunc de PostgreSQL).
     *
     * @return list<array{periode:string,diffusions:int}>
     */
    public function parPeriode(FiltreStats $f, string $granularite): array
    {
        $unite = match ($granularite) {
            'heure' => 'hour',
            'semaine' => 'week',
            'mois' => 'month',
            default => 'day',
        };
        [$where, $params] = $this->filtreSql($f);
        // d.debut est en UTC (sans fuseau) : on regroupe par jour/heure LOCAL du pays d'exploitation.
        $params['fuseau'] = $f->fuseau->getName();
        $sql = "SELECT to_char(date_trunc('$unite', (d.debut AT TIME ZONE 'UTC') AT TIME ZONE :fuseau), 'YYYY-MM-DD\"T\"HH24:MI:SS') AS periode, COUNT(*) AS n
                FROM diffusion d WHERE $where GROUP BY 1 ORDER BY 1";
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, $params);

        return array_map(static fn (array $r) => ['periode' => $r['periode'], 'diffusions' => (int) $r['n']], $rows);
    }

    /**
     * Heures de pointe : diffusions par jour de la semaine (1 = lundi … 7 = dimanche) et heure, en heure locale.
     *
     * @return list<array{jour:int,heure:int,diffusions:int}>
     */
    public function parJourEtHeure(FiltreStats $f): array
    {
        [$where, $params] = $this->filtreSql($f);
        $params['fuseau'] = $f->fuseau->getName();
        $sql = "SELECT EXTRACT(ISODOW FROM l.t)::int AS jour, EXTRACT(HOUR FROM l.t)::int AS heure, COUNT(*) AS n
                  FROM diffusion d, LATERAL (SELECT (d.debut AT TIME ZONE 'UTC') AT TIME ZONE :fuseau AS t) l
                 WHERE $where GROUP BY 1, 2 ORDER BY 1, 2";
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative($sql, $params);

        return array_map(static fn (array $r) => ['jour' => (int) $r['jour'], 'heure' => (int) $r['heure'], 'diffusions' => (int) $r['n']], $rows);
    }

    /**
     * Diffusions comptées selon une caractéristique de l'œuvre (origine, genre ou langue) ; cle null = non renseigné.
     *
     * @return list<array{cle: ?string, diffusions: int}>
     */
    public function parCaracteristiqueOeuvre(FiltreStats $f, string $colonne): array
    {
        if (!\in_array($colonne, ['origine', 'genre', 'langue'], true)) {
            throw new \InvalidArgumentException($colonne);
        }
        [$where, $params] = $this->filtreSql($f);
        $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
            "SELECT o.$colonne AS cle, COUNT(*) AS n FROM diffusion d JOIN oeuvre o ON o.id = d.oeuvre_id
              WHERE $where GROUP BY o.$colonne ORDER BY n DESC, cle",
            $params,
        );

        return array_map(static fn (array $r) => ['cle' => $r['cle'], 'diffusions' => (int) $r['n']], $rows);
    }

    /** @return iterable<Diffusion> */
    public function pourExport(FiltreStats $f, ?CriteresJournal $c = null): iterable
    {
        $qb = $this->filtrer($f)
            ->addSelect('o', 'l', 'a')
            ->join('d.oeuvre', 'o')
            ->join('d.lieu', 'l')
            ->leftJoin('d.appareil', 'a')
            ->orderBy('d.debut', 'ASC');
        $c?->appliquer($qb);

        return $qb->getQuery()->toIterable();
    }

    private function filtrer(FiltreStats $f): QueryBuilder
    {
        $qb = $this->createQueryBuilder('d')
            ->andWhere('d.nbDetections >= :minDet')
            ->setParameter('minDet', $f->detectionsMin);
        if ($f->du !== null) {
            $qb->andWhere('d.debut >= :du')->setParameter('du', $f->du);
        }
        if ($f->au !== null) {
            $qb->andWhere('d.debut < :au')->setParameter('au', $f->au);
        }
        if ($f->lieuId !== null) {
            $qb->andWhere('IDENTITY(d.lieu) = :lieu')->setParameter('lieu', $f->lieuId);
        }
        if ($f->oeuvreId !== null) {
            $qb->andWhere('IDENTITY(d.oeuvre) = :oeuvre')->setParameter('oeuvre', $f->oeuvreId);
        }

        return $qb;
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function filtreSql(FiltreStats $f): array
    {
        $w = ['d.nb_detections >= :minDet'];
        $p = ['minDet' => $f->detectionsMin];
        if ($f->du !== null) {
            $w[] = 'd.debut >= :du';
            $p['du'] = $f->du->format('Y-m-d H:i:s');
        }
        if ($f->au !== null) {
            $w[] = 'd.debut < :au';
            $p['au'] = $f->au->format('Y-m-d H:i:s');
        }
        if ($f->lieuId !== null) {
            $w[] = 'd.lieu_id = :lieu';
            $p['lieu'] = $f->lieuId;
        }
        if ($f->oeuvreId !== null) {
            $w[] = 'd.oeuvre_id = :oeuvre';
            $p['oeuvre'] = $f->oeuvreId;
        }

        return [implode(' AND ', $w), $p];
    }
}
