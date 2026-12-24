<?php

declare(strict_types=1);

namespace App\Indexation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Extrait la piste audio d'une vidéo (clip MP4, MOV, MKV, WEBM…) en M4A (AAC) avec ffmpeg.
 * Une vidéo déposée n'est jamais conservée : seul l'audio est stocké puis indexé.
 */
final class ConvertisseurVideo
{
    /** Extensions traitées comme des vidéos, à convertir avant stockage. */
    public const EXTENSIONS = ['mp4', 'm4v', 'mov', 'mkv', 'webm', 'avi', '3gp'];

    /** Extension du fichier audio produit. */
    public const EXTENSION_SORTIE = 'm4a';

    public function __construct(
        #[Autowire(env: 'FFMPEG_BIN')] private readonly string $ffmpeg = 'ffmpeg',
        private readonly int $delaiSecondes = 110,
    ) {
    }

    public static function estVideo(string $extension): bool
    {
        return \in_array(strtolower($extension), self::EXTENSIONS, true);
    }

    /**
     * Écrit dans $destination la première piste audio de $source, réencodée en AAC 160 kbit/s.
     *
     * @throws \RuntimeException si ffmpeg échoue ou si la vidéo n'a pas de son
     */
    public function versAudio(string $source, string $destination): void
    {
        if (!is_file($source)) {
            throw new \RuntimeException("Vidéo introuvable : $source");
        }
        $process = new Process([
            $this->ffmpeg, '-v', 'error', '-nostdin', '-y',
            '-i', $source,
            '-map', '0:a:0', '-vn', '-sn', '-dn',
            '-c:a', 'aac', '-b:a', '160k',
            '-f', 'ipod', $destination,
        ]);
        $process->setTimeout($this->delaiSecondes);
        try {
            $process->run();
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
            @unlink($destination);
            throw new \RuntimeException('La conversion de la vidéo a pris trop de temps. Déposez plutôt un fichier audio.');
        } catch (\Symfony\Component\Process\Exception\RuntimeException $e) {
            throw new \RuntimeException('Impossible de lancer ffmpeg ('.$this->ffmpeg.') : '.$e->getMessage(), 0, $e);
        }
        if (!$process->isSuccessful() || !is_file($destination) || filesize($destination) === 0) {
            @unlink($destination);
            $sortie = trim($process->getErrorOutput());
            if (str_contains($sortie, 'matches no streams')) {
                throw new \RuntimeException('La vidéo ne contient pas de piste audio.');
            }
            throw new \RuntimeException('Conversion de la vidéo impossible : '.($sortie !== '' ? $sortie : 'code '.$process->getExitCode()));
        }
    }
}
