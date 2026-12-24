<?php

declare(strict_types=1);

namespace App\Tests\Indexation;

use App\Fingerprint\FingerprintConfig;
use App\Indexation\AudioDecoder;
use App\Indexation\ConvertisseurVideo;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/** Extraction de la piste audio d'une vidéo : nécessite ffmpeg (présent dans l'image php). */
final class ConvertisseurVideoTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        try {
            $ffmpeg = (new Process(['ffmpeg', '-version']))->run() === 0;
        } catch (\Throwable) {
            $ffmpeg = false;
        }
        if (!$ffmpeg) {
            self::markTestSkipped('ffmpeg absent.');
        }
        $this->dossier = sys_get_temp_dir().'/labrec-video-'.bin2hex(random_bytes(4));
        mkdir($this->dossier);
    }

    protected function tearDown(): void
    {
        if (!isset($this->dossier)) {
            return;
        }
        foreach (glob($this->dossier.'/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->dossier);
    }

    public function testReconnaitLesExtensionsVideo(): void
    {
        self::assertTrue(ConvertisseurVideo::estVideo('mp4'));
        self::assertTrue(ConvertisseurVideo::estVideo('WEBM'));
        self::assertFalse(ConvertisseurVideo::estVideo('mp3'));
        self::assertFalse(ConvertisseurVideo::estVideo('pdf'));
    }

    public function testExtraitLaPisteAudioDUneVideo(): void
    {
        $video = self::genererVideo($this->dossier.'/clip.mp4', avecSon: true);
        $audio = $this->dossier.'/clip.m4a';

        (new ConvertisseurVideo())->versAudio($video, $audio);

        self::assertFileExists($audio);
        $echantillons = (new AudioDecoder())->decoder($audio);
        // 3 s de son à 11 025 Hz (tolérance pour le remplissage de l'encodeur AAC).
        self::assertEqualsWithDelta(3 * FingerprintConfig::SAMPLE_RATE, \count($echantillons), FingerprintConfig::SAMPLE_RATE * 0.2);
        self::assertGreaterThan(0.1, max(array_map('abs', $echantillons)), 'le son extrait ne doit pas être silencieux');
    }

    public function testRefuseUneVideoSansSon(): void
    {
        $video = self::genererVideo($this->dossier.'/muette.mp4', avecSon: false);

        try {
            (new ConvertisseurVideo())->versAudio($video, $this->dossier.'/muette.m4a');
            self::fail('Une vidéo sans son doit être refusée.');
        } catch (\RuntimeException $e) {
            self::assertSame('La vidéo ne contient pas de piste audio.', $e->getMessage());
        }
        self::assertFileDoesNotExist($this->dossier.'/muette.m4a');
    }

    public function testRefuseUnFichierQuiNestPasUneVideo(): void
    {
        file_put_contents($this->dossier.'/faux.mp4', 'ceci n\'est pas une vidéo');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Conversion de la vidéo impossible');
        (new ConvertisseurVideo())->versAudio($this->dossier.'/faux.mp4', $this->dossier.'/faux.m4a');
    }

    /** Vidéo de 3 s (mire + sinus 440 Hz), encodeurs internes de ffmpeg uniquement. */
    public static function genererVideo(string $chemin, bool $avecSon): string
    {
        $commande = ['ffmpeg', '-v', 'error', '-nostdin', '-y', '-f', 'lavfi', '-i', 'testsrc=size=160x120:rate=10:duration=3'];
        if ($avecSon) {
            array_push($commande, '-f', 'lavfi', '-i', 'sine=frequency=440:sample_rate=44100:duration=3', '-c:a', 'aac');
        }
        array_push($commande, '-c:v', 'mpeg4', '-shortest', $chemin);
        $p = new Process($commande);
        $p->mustRun();

        return $chemin;
    }
}
