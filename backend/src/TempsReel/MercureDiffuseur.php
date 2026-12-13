<?php

declare(strict_types=1);

namespace App\TempsReel;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/** Publie sur le hub Mercure des mises à jour privées (seuls les abonnés munis d'un jeton les reçoivent). */
final class MercureDiffuseur implements Diffuseur
{
    public function __construct(
        private readonly HubInterface $hub,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function publier(string $sujet, array $donnees): void
    {
        try {
            $this->hub->publish(new Update($sujet, json_encode($donnees, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), private: true));
        } catch (\Throwable $e) {
            // Hub absent ou injoignable : l'alerte reste visible dans la cloche (calculée à la demande).
            $this->logger->warning('Publication Mercure impossible : {message}', ['message' => $e->getMessage(), 'sujet' => $sujet]);
        }
    }
}
