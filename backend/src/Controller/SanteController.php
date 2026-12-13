<?php

declare(strict_types=1);

namespace App\Controller;

use App\Fingerprint\FingerprintConfig;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Sonde de disponibilité (Docker, supervision) et version d'algorithme attendue par l'appli. */
final class SanteController
{
    #[Route('/api/sante', name: 'sante', methods: ['GET'])]
    public function __invoke(Connection $db): JsonResponse
    {
        try {
            $db->executeQuery('SELECT 1');
            $base = true;
        } catch (\Throwable) {
            $base = false;
        }

        return new JsonResponse(['ok' => $base, 'base' => $base, 'algoVersion' => FingerprintConfig::ALGO_VERSION], $base ? 200 : 503);
    }
}
