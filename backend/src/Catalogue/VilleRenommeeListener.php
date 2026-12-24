<?php

declare(strict_types=1);

namespace App\Catalogue;

use App\Entity\Referentiel;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Les lieux gardent le nom de leur ville : renommer une ville de la liste gérée renomme celle de ses lieux,
 * dans la même transaction. Les tranches de barème « zone » ne sont pas touchées : un barème est versionné
 * et ses anciennes versions doivent rester telles qu'elles ont servi.
 */
#[AsEntityListener(event: Events::preUpdate, method: 'preUpdate', entity: Referentiel::class)]
final class VilleRenommeeListener
{
    public function preUpdate(Referentiel $referentiel, PreUpdateEventArgs $args): void
    {
        if ($referentiel->getType() !== Referentiel::VILLE || !$args->hasChangedField('libelle')) {
            return;
        }
        $ancien = (string) $args->getOldValue('libelle');
        $nouveau = (string) $args->getNewValue('libelle');
        if ($ancien === '' || $ancien === $nouveau) {
            return;
        }
        $args->getObjectManager()->getConnection()->executeStatement(
            'UPDATE lieu SET ville = :nouveau WHERE ville = :ancien',
            ['nouveau' => $nouveau, 'ancien' => $ancien],
        );
    }
}
