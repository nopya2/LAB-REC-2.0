<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\VerifierAppareils;
use App\Surveillance\SurveillanceAppareils;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Détection des appareils inactifs (voir App\Schedule). */
#[AsMessageHandler]
final class SurveillanceHandler
{
    public function __construct(
        private readonly SurveillanceAppareils $surveillance,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(VerifierAppareils $m): void
    {
        $this->em->clear();
        foreach ($this->surveillance->detecterInactifs(new \DateTimeImmutable()) as $e) {
            $this->logger->warning('Appareil inactif : {message}', ['message' => $e->getMessage()]);
        }
    }
}
