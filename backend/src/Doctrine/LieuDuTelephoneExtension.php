<?php

declare(strict_types=1);

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Lieu;
use App\Surveillance\SurveillanceAppareils;
use Doctrine\ORM\QueryBuilder;

/**
 * Un téléphone enrôlé ne voit que son lieu dans /api/lieux (nom, adresse, exploitant des autres lieux :
 * rien à faire sur un appareil posé dans un bar). Sans lieu encore fixé, il voit les lieux actifs pour choisir le sien.
 */
final class LieuDuTelephoneExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private readonly SurveillanceAppareils $surveillance)
    {
    }

    public function applyToCollection(QueryBuilder $qb, QueryNameGeneratorInterface $noms, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->restreindre($qb, $noms, $resourceClass);
    }

    public function applyToItem(QueryBuilder $qb, QueryNameGeneratorInterface $noms, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->restreindre($qb, $noms, $resourceClass);
    }

    private function restreindre(QueryBuilder $qb, QueryNameGeneratorInterface $noms, string $resourceClass): void
    {
        if ($resourceClass !== Lieu::class || !$this->surveillance->estJetonAppareil()) {
            return;
        }
        $alias = $qb->getRootAliases()[0];
        $lieu = $this->surveillance->lieuImpose();
        if ($lieu === null) {
            $qb->andWhere("$alias.actif = true");

            return;
        }
        $p = $noms->generateParameterName('lieuTelephone');
        $qb->andWhere("$alias.id = :$p")->setParameter($p, $lieu->getId());
    }
}
