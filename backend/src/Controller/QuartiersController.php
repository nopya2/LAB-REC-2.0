<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Quartiers déjà saisis sur les lieux, pour les suggérer à la saisie d'un lieu (sans imposer de liste fermée).
 * ?ville=… limite aux lieux de cette ville. Les plus fréquents d'abord.
 */
#[IsGranted('ROLE_AGENT')]
final class QuartiersController extends AbstractController
{
    public function __construct(private readonly Connection $db)
    {
    }

    #[Route('/api/quartiers', name: 'quartiers', methods: ['GET'])]
    public function __invoke(Request $requete): JsonResponse
    {
        $ville = trim((string) $requete->query->get('ville', ''));
        $lignes = $this->db->fetchAllAssociative(
            'SELECT quartier, COUNT(*) AS nb FROM lieu
             WHERE quartier IS NOT NULL AND quartier <> \'\''.($ville !== '' ? ' AND ville = :ville' : '').'
             GROUP BY quartier ORDER BY nb DESC, quartier ASC LIMIT 500',
            $ville !== '' ? ['ville' => $ville] : [],
        );

        return $this->json(array_map(static fn (array $l) => ['quartier' => $l['quartier'], 'nbLieux' => (int) $l['nb']], $lignes));
    }
}
