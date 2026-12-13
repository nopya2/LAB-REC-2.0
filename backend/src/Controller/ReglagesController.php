<?php

declare(strict_types=1);

namespace App\Controller;

use App\Fingerprint\FingerprintConfig;
use App\Reglages\Reglages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Seuil de confiance et paramètres de comptage, réglables à chaud. */
final class ReglagesController extends AbstractController
{
    public function __construct(private readonly Reglages $reglages)
    {
    }

    #[Route('/api/reglages', name: 'reglages_lire', methods: ['GET'])]
    #[IsGranted('ROLE_AGENT')]
    public function lire(): JsonResponse
    {
        $valeurs = $this->reglages->tous();
        $liste = [];
        foreach (Reglages::DEFINITIONS as $cle => $def) {
            $liste[] = ['cle' => $cle, 'valeur' => $valeurs[$cle]] + $def;
        }

        return $this->json(['reglages' => $liste, 'algoVersion' => FingerprintConfig::ALGO_VERSION]);
    }

    #[Route('/api/reglages', name: 'reglages_modifier', methods: ['PUT', 'PATCH'])]
    #[IsGranted('ROLE_ADMIN')]
    public function modifier(Request $r): JsonResponse
    {
        $valeurs = json_decode($r->getContent(), true);
        if (!is_array($valeurs)) {
            return $this->json(['title' => 'Requête invalide', 'detail' => 'Corps JSON attendu : {"cle": valeur, …}'], 400);
        }
        $erreurs = $this->reglages->modifier($valeurs);
        if ($erreurs !== []) {
            return $this->json(['title' => 'Valeurs invalides', 'detail' => implode(' ', $erreurs)], 422);
        }

        return $this->lire();
    }
}
