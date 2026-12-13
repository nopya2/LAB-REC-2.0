<?php

declare(strict_types=1);

namespace App\Audit;

use App\Entity\AvisRedevance;
use App\Entity\Lieu;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Un lieu qui a des avis de redevance ne peut pas être supprimé (désactivez-le plutôt). */
#[AsEntityListener(event: Events::preRemove, entity: Lieu::class)]
final class LieuFactureListener
{
    public function preRemove(Lieu $lieu, PreRemoveEventArgs $args): void
    {
        $n = $args->getObjectManager()->getRepository(AvisRedevance::class)->count(['lieu' => $lieu]);
        if ($n > 0) {
            throw new ConflictHttpException(\sprintf('Ce lieu a %d avis de redevance : il ne peut pas être supprimé. Désactivez-le plutôt.', $n));
        }
    }
}
