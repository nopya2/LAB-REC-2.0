<?php

declare(strict_types=1);

namespace App\Audit;

use App\Entity\AyantDroit;
use App\Entity\CleRepartition;
use App\Entity\RepartitionLigne;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Un ayant droit cité dans des clés ou des répartitions ne peut pas être supprimé (désactivez-le plutôt). */
#[AsEntityListener(event: Events::preRemove, entity: AyantDroit::class)]
final class AyantDroitListener
{
    public function preRemove(AyantDroit $a, PreRemoveEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $cles = $em->getRepository(CleRepartition::class)->count(['ayantDroit' => $a]);
        $lignes = $em->getRepository(RepartitionLigne::class)->count(['ayantDroit' => $a]);
        if ($cles > 0 || $lignes > 0) {
            throw new ConflictHttpException(\sprintf('%s figure dans %d clé(s) de répartition et %d ligne(s) de reversement : désactivez-le plutôt.', $a->getNom(), $cles, $lignes));
        }
    }
}
