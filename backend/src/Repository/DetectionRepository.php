<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Detection;
use App\Statistiques\FiltreStats;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Detection> */
class DetectionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Detection::class);
    }

    /** @return array{total:int,reconnues:int} fenêtres analysées et reconnues */
    public function compter(FiltreStats $f): array
    {
        $qb = $this->createQueryBuilder('d')
            ->select('COUNT(d.id) AS total, COUNT(IDENTITY(d.oeuvre)) AS reconnues');
        if ($f->du !== null) {
            $qb->andWhere('d.captureLe >= :du')->setParameter('du', $f->du);
        }
        if ($f->au !== null) {
            $qb->andWhere('d.captureLe < :au')->setParameter('au', $f->au);
        }
        if ($f->lieuId !== null) {
            $qb->andWhere('IDENTITY(d.lieu) = :lieu')->setParameter('lieu', $f->lieuId);
        }
        if ($f->oeuvreId !== null) {
            $qb->andWhere('IDENTITY(d.oeuvre) = :oeuvre')->setParameter('oeuvre', $f->oeuvreId);
        }
        $r = $qb->getQuery()->getSingleResult();

        return ['total' => (int) $r['total'], 'reconnues' => (int) $r['reconnues']];
    }
}
