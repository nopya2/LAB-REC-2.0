<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Oeuvre;
use App\Indexation\ConvertisseurVideo;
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

/**
 * Dépôt du fichier audio d'une oeuvre et lancement de l'indexation asynchrone.
 * Une vidéo est acceptée : sa piste audio est extraite en M4A et la vidéo n'est pas conservée.
 */
#[IsGranted('ROLE_ADMIN')]
final class OeuvreAudioController extends AbstractController
{
    private const EXTENSIONS_AUDIO = ['mp3', 'wav', 'm4a', 'aac', 'ogg', 'oga', 'flac', 'opus', 'wma'];
    private const TAILLE_MAX_AUDIO = 60 * 1024 * 1024;
    private const TAILLE_MAX_VIDEO = 200 * 1024 * 1024;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $bus,
        private readonly ConvertisseurVideo $convertisseur,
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
        $video = ConvertisseurVideo::estVideo($ext);
        if (!$video && !in_array($ext, self::EXTENSIONS_AUDIO, true)) {
            return $this->erreur('Format non pris en charge ('.$ext.'). Formats acceptés : '.implode(', ', self::EXTENSIONS_AUDIO)
                .', et en vidéo (son extrait automatiquement) : '.implode(', ', ConvertisseurVideo::EXTENSIONS).'.');
        }
        if ($fichier->getSize() > ($video ? self::TAILLE_MAX_VIDEO : self::TAILLE_MAX_AUDIO)) {
            return $this->erreur($video ? 'Vidéo trop volumineuse (200 Mo maximum).' : 'Fichier trop volumineux (60 Mo maximum).');
        }

        if (!is_dir($this->dossierAudio) && !mkdir($this->dossierAudio, 0775, true) && !is_dir($this->dossierAudio)) {
            throw new \RuntimeException('Dossier de stockage inaccessible : '.$this->dossierAudio);
        }
        $ancien = $oeuvre->getFichierAudio();
        $base = sprintf('%d-%s', $oeuvre->getId(), bin2hex(random_bytes(6)));
        $original = $fichier->getClientOriginalName();
        if ($video) {
            // La vidéo transite par le dossier de stockage, puis seule la piste audio est gardée.
            $nom = $base.'.'.ConvertisseurVideo::EXTENSION_SORTIE;
            $temporaire = $base.'-video.'.$ext;
            $fichier->move($this->dossierAudio, $temporaire);
            try {
                $this->convertisseur->versAudio($this->dossierAudio.'/'.$temporaire, $this->dossierAudio.'/'.$nom);
            } catch (\RuntimeException $e) {
                return $this->erreur(str_replace($this->dossierAudio.'/'.$temporaire, $original, $e->getMessage()));
            } finally {
                @unlink($this->dossierAudio.'/'.$temporaire);
            }
        } else {
            $nom = $base.'.'.$ext;
            $fichier->move($this->dossierAudio, $nom);
        }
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
