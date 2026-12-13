<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Accepte les corps de requête compressés (« Content-Encoding: gzip »).
 *
 * Le téléphone d'écoute envoie une fenêtre d'empreintes toutes les 6 s : compressées, elles pèsent
 * environ 60 % de moins, ce qui divise d'autant le forfait data de chaque lieu. Le corps est
 * décompressé avant la sécurité et API Platform, qui le lisent comme un JSON ordinaire.
 * Les requêtes non compressées (anciennes versions de l'appli, backoffice) passent sans changement.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 256)]
final class DecompressionRequeteListener
{
    /** Taille maximale une fois décompressé : une fenêtre fait ~32 Ko, l'import le plus lourd quelques centaines. */
    public const TAILLE_MAX = 4 * 1024 * 1024;

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $requete = $event->getRequest();
        $encodage = strtolower(trim((string) $requete->headers->get('Content-Encoding', '')));
        if ($encodage === '' || $encodage === 'identity') {
            return;
        }
        if ($encodage !== 'gzip') {
            $event->setResponse(new JsonResponse(['detail' => 'Encodage de requête non pris en charge : utilisez gzip.'], 415));

            return;
        }

        $corps = @gzdecode($requete->getContent(), self::TAILLE_MAX);
        if ($corps === false) {
            $event->setResponse(new JsonResponse(['detail' => 'Corps compressé illisible ou trop volumineux.'], 400));

            return;
        }

        $serveur = $requete->server->all();
        unset($serveur['HTTP_CONTENT_ENCODING']);
        $serveur['CONTENT_LENGTH'] = (string) \strlen($corps);
        $requete->initialize(
            $requete->query->all(),
            $requete->request->all(),
            $requete->attributes->all(),
            $requete->cookies->all(),
            $requete->files->all(),
            $serveur,
            $corps,
        );
    }
}
