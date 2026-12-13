<?php

declare(strict_types=1);

namespace App\Redevance;

use App\Entity\BaremeVersion;
use App\Entity\Lieu;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Trouve la version de barème applicable à un lieu :
 *  - le barème imposé sur la fiche du lieu, s'il y en a un ;
 *  - sinon la version active ce jour-là dont les types d'établissement comprennent le type du lieu
 *    (un type n'appartient qu'à un barème actif à une date donnée, voir BaremeController).
 *
 * La période facturée est celle de la périodicité de la version, et c'est la version en vigueur
 * le premier jour de la période qui s'applique.
 */
final class BaremeResolver
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function versionAu(Lieu $lieu, \DateTimeImmutable $jour): ?BaremeVersion
    {
        $impose = $lieu->getBaremeImpose();
        if ($impose !== null) {
            return $impose->isActif() ? $impose->versionAu($jour) : null;
        }

        /** @var list<BaremeVersion> $versions */
        $versions = $this->em->createQueryBuilder()
            ->select('v', 'b')
            ->from(BaremeVersion::class, 'v')
            ->join('v.bareme', 'b')
            ->where('b.actif = true')
            ->andWhere('v.validDu <= :j')
            ->andWhere('v.validAu IS NULL OR v.validAu >= :j')
            ->setParameter('j', $jour->format('Y-m-d'))
            ->orderBy('v.validDu', 'DESC')
            ->getQuery()
            ->getResult();
        foreach ($versions as $v) {
            if (\in_array($lieu->getType(), $v->getTypesEtablissement(), true)) {
                return $v;
            }
        }

        return null;
    }

    /**
     * Version et période applicables pour le jour donné (la période qui contient ce jour).
     *
     * @return array{0:BaremeVersion,1:Periode}|null
     */
    public function resoudre(Lieu $lieu, \DateTimeImmutable $jour): ?array
    {
        $v = $this->versionAu($lieu, $jour);
        if ($v === null) {
            return null;
        }
        $periode = Periode::contenant($v->getPeriodicite(), $jour);
        $auDebut = $this->versionAu($lieu, $periode->debut);
        if ($auDebut !== null && $auDebut->getPeriodicite() === $v->getPeriodicite()) {
            $v = $auDebut;
        }

        return [$v, $periode];
    }
}
