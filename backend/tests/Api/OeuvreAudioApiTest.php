<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Tests\Indexation\ConvertisseurVideoTest;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Process\Process;

/** Dépôt du fichier d'une œuvre : formats audio, et vidéo convertie en M4A sans garder la vidéo. */
#[Group('api')]
final class OeuvreAudioApiTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $tmp;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        try {
            $em->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Base de test injoignable ('.$e->getMessage().').');
        }
        if ((new Process(['ffmpeg', '-version']))->run() !== 0) {
            self::markTestSkipped('ffmpeg absent.');
        }
        $app = new Application(static::$kernel);
        $app->setAutoExit(false);
        foreach ([
            ['command' => 'lexik:jwt:generate-keypair', '--skip-if-exists' => true],
            ['command' => 'doctrine:schema:drop', '--full-database' => true, '--force' => true],
            ['command' => 'doctrine:migrations:migrate', '--allow-no-migration' => true],
            ['command' => 'app:installer'],
        ] as $commande) {
            $sortie = new BufferedOutput();
            $input = new ArrayInput($commande);
            $input->setInteractive(false);
            self::assertSame(0, $app->run($input, $sortie), $commande['command'].' : '.$sortie->fetch());
        }
        $this->tmp = sys_get_temp_dir().'/labrec-depot-'.bin2hex(random_bytes(4));
        mkdir($this->tmp);
    }

    protected function tearDown(): void
    {
        if (isset($this->tmp)) {
            foreach (glob($this->tmp.'/*') ?: [] as $f) {
                unlink($f);
            }
            @rmdir($this->tmp);
        }
        parent::tearDown();
    }

    public function testUneVideoDeposeeEstConvertieEnAudio(): void
    {
        $admin = $this->jeton();
        $id = $this->creerOeuvre($admin);
        $dossierAudio = (string) static::getContainer()->getParameter('app.audio_dir');

        $video = ConvertisseurVideoTest::genererVideo($this->tmp.'/Artiste - Clip.mp4', avecSon: true);
        [$code, $r] = $this->deposer($admin, $id, $video);
        self::assertSame(202, $code, json_encode($r));
        self::assertSame('en_attente', $r['statutIndexation']);
        self::assertSame('Artiste - Clip.mp4', $r['nomFichierOriginal'], 'le nom d\'origine reste visible');

        // Seul l'audio est stocké : un .m4a, et aucune trace de la vidéo.
        $stockes = array_map('basename', glob($dossierAudio.'/'.$id.'-*') ?: []);
        self::assertCount(1, $stockes, implode(', ', $stockes));
        self::assertStringEndsWith('.m4a', $stockes[0]);
        $this->fichiersAEffacer[] = $dossierAudio.'/'.$stockes[0];

        // Une vidéo sans son est refusée avec un message clair, sans rien laisser sur le disque.
        $muette = ConvertisseurVideoTest::genererVideo($this->tmp.'/muette.mp4', avecSon: false);
        [$code, $r] = $this->deposer($admin, $id, $muette);
        self::assertSame(400, $code);
        self::assertSame('La vidéo ne contient pas de piste audio.', $r['detail']);
        self::assertCount(1, glob($dossierAudio.'/'.$id.'-*') ?: [], 'le fichier précédent est conservé');

        // Un format qui n'est ni audio ni vidéo reste refusé, et le message cite les vidéos acceptées.
        file_put_contents($this->tmp.'/notes.pdf', '%PDF-1.4');
        [$code, $r] = $this->deposer($admin, $id, $this->tmp.'/notes.pdf');
        self::assertSame(400, $code);
        self::assertStringContainsString('mp4', $r['detail']);

        foreach ($this->fichiersAEffacer as $f) {
            @unlink($f);
        }
    }

    /** @var list<string> */
    private array $fichiersAEffacer = [];

    private function creerOeuvre(string $jeton): int
    {
        $this->client->request('POST', '/api/oeuvres', server: [
            'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$jeton,
        ], content: json_encode(['titre' => 'Clip', 'artiste' => 'Artiste']));
        self::assertSame(201, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());

        return (int) json_decode((string) $this->client->getResponse()->getContent(), true)['id'];
    }

    /** @return array{0:int,1:mixed} */
    private function deposer(string $jeton, int $id, string $chemin): array
    {
        $copie = $chemin.'.envoi';
        copy($chemin, $copie); // le contrôleur déplace le fichier reçu
        $this->client->request('POST', "/api/oeuvres/$id/audio",
            files: ['fichier' => new UploadedFile($copie, basename($chemin), null, null, true)],
            server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$jeton],
        );
        $r = $this->client->getResponse();

        return [$r->getStatusCode(), json_decode((string) $r->getContent(), true)];
    }

    private function jeton(): string
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'admin@labrec.local', 'password' => 'admin1234']);

        return json_decode((string) $this->client->getResponse()->getContent(), true)['token'];
    }
}
