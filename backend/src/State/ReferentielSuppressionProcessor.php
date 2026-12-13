<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Referentiel;
use App\Repository\ReferentielRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Une valeur encore utilisée ne se supprime pas (les lieux et les barèmes gardent son code) : 409, avec le conseil
 * de la désactiver. Une valeur jamais utilisée (saisie par erreur) se supprime normalement.
 *
 * @implements ProcessorInterface<Referentiel, null>
 */
final class ReferentielSuppressionProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.remove_processor')]
        private readonly ProcessorInterface $suppression,
        private readonly ReferentielRepository $referentiels,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        \assert($data instanceof Referentiel);
        $n = $this->referentiels->utilisations($data);
        if ($n > 0) {
            throw new ConflictHttpException(\sprintf('« %s » sert encore à %d fiche(s) : désactivez cette valeur plutôt, elle ne sera plus proposée.', $data->getLibelle(), $n));
        }

        return $this->suppression->process($data, $operation, $uriVariables, $context);
    }
}
