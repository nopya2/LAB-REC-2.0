<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Oeuvre;
use App\Message\IndexerOeuvre;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Dépôt du fichier audio d'une oeuvre et lancement de l'indexation asynchrone. */
#[IsGranted('ROLE_ADMIN')]
final class OeuvreAudioController extends AbstractController
{
    private const EXTENSIONS = ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'oga', 'flac', 'opus', 'wma'];
    private const TAILLE_MAX = 60 * 1024 * 1024;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $bus,
        #[Autowire('%app.audio_dir%')] private readonly string $dossierAudio,
    ) {
    }

    #[Route('/api/oeuvres/{id}/audio', name: 'oeuvre_audio_upload', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function deposer(Oeuvre $oeuvre, Request $request): JsonResponse
    {
        $fichier = $request->files->get('fichier');
        if (!$fichier instanceof UploadedFile || !$fichier->isValid()) {
            return $this->erreur('Envoyez un fichier audio dans le champ « fichier ». '.($fichier instanceof UploadedFile ? $fichier->getErrorMessage() : ''));
        }
        $ext = strtolower($fichier->getClientOriginalExtension() ?: (string) $fichier->guessExtension());
        if (!in_array($ext, self::EXTENSIONS, true)) {
            return $this->erreur('Format non pris en charge ('.$ext.'). Formats acceptés : '.implode(', ', self::EXTENSIONS).'.');
        }
        if ($fichier->getSize() > self::TAILLE_MAX) {
            return $this->erreur('Fichier trop volumineux (60 Mo maximum).');
        }

        if (!is_dir($this->dossierAudio) && !mkdir($this->dossierAudio, 0775, true) && !is_dir($this->dossierAudio)) {
            throw new \RuntimeException('Dossier de stockage inaccessible : '.$this->dossierAudio);
        }
        $ancien = $oeuvre->getFichierAudio();
        $nom = sprintf('%d-%s.%s', $oeuvre->getId(), bin2hex(random_bytes(6)), $ext);
        $original = $fichier->getClientOriginalName();
        $fichier->move($this->dossierAudio, $nom);
        if ($ancien !== null && is_file($this->dossierAudio.'/'.$ancien)) {
            @unlink($this->dossierAudio.'/'.$ancien);
        }

        $oeuvre->setFichierAudio($nom, mb_substr($original, 0, 255));
        $oeuvre->setStatutIndexation(Oeuvre::STATUT_EN_ATTENTE);
        $this->em->flush();
        $this->bus->dispatch(new IndexerOeuvre((int) $oeuvre->getId()));

        return $this->statut($oeuvre, Response::HTTP_ACCEPTED);
    }

    #[Route('/api/oeuvres/{id}/reindexer', name: 'oeuvre_reindexer', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function reindexer(Oeuvre $oeuvre): JsonResponse
    {
        if ($oeuvre->getFichierAudio() === null) {
            return $this->erreur('Cette oeuvre n\'a pas encore de fichier audio.');
        }
        $oeuvre->setStatutIndexation(Oeuvre::STATUT_EN_ATTENTE);
        $this->em->flush();
        $this->bus->dispatch(new IndexerOeuvre((int) $oeuvre->getId()));

        return $this->statut($oeuvre, Response::HTTP_ACCEPTED);
    }

    private function statut(Oeuvre $o, int $code): JsonResponse
    {
        return $this->json([
            'id' => $o->getId(),
            'statutIndexation' => $o->getStatutIndexation(),
            'nomFichierOriginal' => $o->getNomFichierOriginal(),
        ], $code);
    }

    private function erreur(string $message): JsonResponse
    {
        return $this->json(['title' => 'Requête invalide', 'detail' => trim($message)], Response::HTTP_BAD_REQUEST);
    }
}
