<?php

declare(strict_types=1);

namespace App\Audit;

use App\Entity\Bareme;
use App\Entity\BaremeVersion;
use App\Redevance\RegleMetierException;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Réactiver un barème ne doit pas faire relever un même type d'établissement de deux barèmes actifs à la même date
 * (même règle qu'à la création d'une version, voir BaremeController::verifierChevauchement).
 */
#[AsEntityListener(event: Events::preUpdate, entity: Bareme::class)]
final class BaremeActivationListener
{
    public function preUpdate(Bareme $bareme, PreUpdateEventArgs $args): void
    {
        if (!$args->hasChangedField('actif') || $args->getNewValue('actif') !== true) {
            return;
        }
        /** @var list<BaremeVersion> $autres */
        $autres = $args->getObjectManager()->createQueryBuilder()
            ->select('v', 'b')->from(BaremeVersion::class, 'v')->join('v.bareme', 'b')
            ->where('b.actif = true')->andWhere('b <> :moi')
            ->setParameter('moi', $bareme)
            ->getQuery()->getResult();

        foreach ($bareme->getVersions() as $mienne) {
            foreach ($autres as $autre) {
                $communs = array_intersect($mienne->getTypesEtablissement(), $autre->getTypesEtablissement());
                if ($communs !== [] && self::seChevauchent($mienne, $autre)) {
                    throw new RegleMetierException(\sprintf(
                        'Impossible de réactiver : type(s) %s déjà couvert(s) par le barème actif « %s » sur la même période.',
                        implode(', ', $communs),
                        $autre->getBareme()->getNom(),
                    ));
                }
            }
        }
    }

    private static function seChevauchent(BaremeVersion $a, BaremeVersion $b): bool
    {
        return ($a->getValidAu() === null || $a->getValidAu() >= $b->getValidDu())
            && ($b->getValidAu() === null || $b->getValidAu() >= $a->getValidDu());
    }
}
