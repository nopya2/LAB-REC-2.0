<?php

declare(strict_types=1);

namespace App\Controller;

use App\Catalogue\IndexLocal;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Index allégé du catalogue pour la reconnaissance hors ligne sur le téléphone. Le téléphone renvoie l'ETag reçu
 * (If-None-Match) : tant que le catalogue n'a pas changé, la réponse est un 304 sans contenu.
 */
final class IndexLocalController extends AbstractController
{
    #[Route('/api/catalogue/index-local', name: 'catalogue_index_local', methods: ['GET'])]
    #[IsGranted('ROLE_APPAREIL')]
    public function __invoke(Request $r, IndexLocal $index): Response
    {
        $version = $index->version();
        $etag = '"'.$version.'"';
        if (\in_array($etag, $r->getETags(), true) || \in_array($version, $r->getETags(), true)) {
            return new Response(null, 304, ['ETag' => $etag, 'X-LabRec-Index-Version' => $version]);
        }
        [$version, $chemin] = $index->fichier();

        $reponse = new BinaryFileResponse($chemin, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Encoding' => 'gzip',
            'X-LabRec-Index-Version' => $version,
            'Cache-Control' => 'private, no-cache',
        ], false, null, false, false);
        $reponse->setEtag($version);

        return $reponse;
    }
}
