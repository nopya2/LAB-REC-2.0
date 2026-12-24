<?php

declare(strict_types=1);

namespace App\Indexation;

use App\Fingerprint\FingerprintConfig;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;

/**
 * Décode n'importe quel fichier audio (MP3, WAV, M4A, OGG, FLAC…) avec ffmpeg ; les vidéos sont
 * converties en M4A au dépôt (ConvertisseurVideo)
 * en PCM mono 11 025 Hz, le format attendu par le Fingerprinter.
 */
final class AudioDecoder
{
    public function __construct(
        #[Autowire(env: 'FFMPEG_BIN')] private readonly string $ffmpeg = 'ffmpeg',
        /** Au-delà, l'audio est tronqué (mémoire du worker). */
        private readonly int $dureeMaxSecondes = 900,
    ) {
    }

    /** @return list<float> */
    public function decoder(string $chemin): array
    {
        if (!is_file($chemin)) {
            throw new \RuntimeException("Fichier audio introuvable : $chemin");
        }
        $process = new Process([
            $this->ffmpeg, '-v', 'error', '-nostdin',
            '-i', $chemin,
            '-t', (string) $this->dureeMaxSecondes,
            '-vn', '-ac', '1', '-ar', (string) FingerprintConfig::SAMPLE_RATE,
            '-f', 's16le', '-acodec', 'pcm_s16le', 'pipe:1',
        ]);
        $process->setTimeout(300);
        try {
            $process->run();
        } catch (\Symfony\Component\Process\Exception\RuntimeException $e) {
            throw new \RuntimeException('Impossible de lancer ffmpeg ('.$this->ffmpeg.') : '.$e->getMessage(), 0, $e);
        }
        if (!$process->isSuccessful()) {
            throw new \RuntimeException('ffmpeg a échoué : '.trim($process->getErrorOutput() ?: 'code '.$process->getExitCode()));
        }

        return self::pcm16VersFlottants($process->getOutput());
    }

    /** @return list<float> */
    public static function pcm16VersFlottants(string $octets): array
    {
        if ($octets === '') {
            return [];
        }
        $ints = unpack('s*', $octets); // petit-boutiste sur toutes les plateformes ciblées
        $out = [];
        foreach ($ints as $v) {
            $out[] = $v / 32767.0;
        }

        return $out;
    }

    /**
     * Lecture d'un WAV PCM 16 bits mono 11 025 Hz sans ffmpeg (tests, vecteurs).
     *
     * @return list<float>
     */
    public static function lireWav(string $chemin): array
    {
        $data = file_get_contents($chemin);
        if ($data === false || substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WAVE') {
            throw new \RuntimeException("WAV invalide : $chemin");
        }
        $pos = 12;
        $fmt = null;
        while ($pos + 8 <= strlen($data)) {
            $id = substr($data, $pos, 4);
            $len = unpack('V', substr($data, $pos + 4, 4))[1];
            if ($id === 'fmt ') {
                $fmt = unpack('vformat/vchannels/Vrate/Vbyterate/vblock/vbits', substr($data, $pos + 8, 16));
            } elseif ($id === 'data') {
                if ($fmt === null || $fmt['format'] !== 1 || $fmt['channels'] !== 1 || $fmt['bits'] !== 16 || $fmt['rate'] !== FingerprintConfig::SAMPLE_RATE) {
                    throw new \RuntimeException('WAV attendu : PCM 16 bits mono 11 025 Hz.');
                }

                return self::pcm16VersFlottants(substr($data, $pos + 8, $len));
            }
            $pos += 8 + $len + ($len & 1);
        }
        throw new \RuntimeException("Pas de données dans $chemin");
    }

    /** @param list<float> $samples */
    public static function ecrireWav(string $chemin, array $samples): void
    {
        $pcm = '';
        foreach ($samples as $s) {
            $pcm .= pack('v', ((int) round(max(-1.0, min(1.0, $s)) * 32767)) & 0xFFFF);
        }
        $sr = FingerprintConfig::SAMPLE_RATE;
        $header = 'RIFF'.pack('V', 36 + strlen($pcm)).'WAVE'
            .'fmt '.pack('VvvVVvv', 16, 1, 1, $sr, $sr * 2, 2, 16)
            .'data'.pack('V', strlen($pcm));
        file_put_contents($chemin, $header.$pcm);
    }
}
