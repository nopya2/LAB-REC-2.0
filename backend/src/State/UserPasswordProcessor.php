<?php

declare(strict_types=1);

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Hache le mot de passe saisi avant l'enregistrement d'un utilisateur.
 *
 * @implements ProcessorInterface<User, User>
 */
final class UserPasswordProcessor implements ProcessorInterface
{
    /** @param ProcessorInterface<User, User> $persist */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')] private readonly ProcessorInterface $persist,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): User
    {
        \assert($data instanceof User);
        $plain = $data->getPlainPassword();
        if ($plain !== null && $plain !== '') {
            $data->setPassword($this->hasher->hashPassword($data, $plain));
            $data->eraseCredentials();
        } elseif ($operation instanceof Post) {
            throw new UnprocessableEntityHttpException('plainPassword : le mot de passe est obligatoire.');
        }

        return $this->persist->process($data, $operation, $uriVariables, $context);
    }
}
