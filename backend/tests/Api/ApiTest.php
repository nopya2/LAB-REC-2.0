<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Demo\BarSimulator;
use App\Demo\Rng;
use App\Demo\SongSynth;
use App\Entity\Lieu;
use App\Entity\Oeuvre;
use App\Fingerprint\FingerprintConfig;
use App\Fingerprint\Fingerprinter;
use App\Indexation\Indexer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests de bout en bout de l'API HTTP (sécurité, reconnaissance, comptage, statistiques, export),
 * sur une vraie base PostgreSQL : DATABASE_URL suffixée « _test » (voir .env.test).
 * Ignorés si la base de test est injoignable.
 */
#[Group('api')]
final class ApiTest extends WebTestCase
{
    private const SR = FingerprintConfig::SAMPLE_RATE;

    private static bool $schemaPret = false;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        if (!self::$schemaPret) {
            $em = static::getContainer()->get(EntityManagerInterface::class);
            try {
                $em->getConnection()->executeQuery('SELECT 1');
            } catch (\Throwable $e) {
                self::markTestSkipped('Base de test injoignable ('.$e->getMessage().'). Créez-la : bin/console doctrine:database:create --env=test');
            }
            // Schéma créé par les vraies migrations, puis comptes initiaux comme en production.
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
            self::$schemaPret = true;
        }
    }

    public function testConnexionEtDroitsParRole(): void
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'agent@labrec.local', 'password' => 'mauvais']);
        self::assertResponseStatusCodeSame(401);

        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        $admin = $this->jeton('admin@labrec.local', 'admin1234');

        self::assertSame(401, $this->appel('GET', '/api/lieux')[0]);
        self::assertSame(200, $this->appel('GET', '/api/lieux', $agent)[0], 'Les attributs security d\'API Platform doivent fonctionner');
        self::assertSame(200, $this->appel('GET', '/api/stats/resume', $agent)[0]);
        self::assertSame(403, $this->appel('POST', '/api/oeuvres', $agent, ['titre' => 'x', 'artiste' => 'y'])[0]);
        self::assertSame(403, $this->appel('GET', '/api/utilisateurs', $agent)[0]);
        self::assertSame(403, $this->appel('PATCH', '/api/reglages', $agent, ['match.score_min' => 20])[0]);
        self::assertSame(200, $this->appel('GET', '/api/utilisateurs', $admin)[0]);
        [$code, $oeuvre] = $this->appel('POST', '/api/oeuvres', $admin, ['titre' => 'Essai', 'artiste' => 'Test', 'isrc' => 'GA-ABC-26-00001']);
        self::assertSame(201, $code);
        self::assertSame('GAABC2600001', $oeuvre['isrc']);
    }

    /**
     * Le parcours complet du téléphone : un titre joué 40 s dans un lieu bruyant, envoyé en
     * fenêtres de 12 s toutes les 6 s → une seule diffusion, visible dans les stats et l'export.
     */
    public function testUnPassageEnregistreParLeTelephoneDonneUneDiffusion(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $lieu = (new Lieu())->setNom('Bar du test')->setType('bar')->setVille('Libreville');
        $oeuvre = (new Oeuvre())->setTitre('Titre témoin')->setArtiste('Artiste témoin');
        $em->persist($lieu);
        $em->persist($oeuvre);
        $em->flush();
        $morceau = SongSynth::song(42, 60);
        static::getContainer()->get(Indexer::class)->indexerEchantillons($oeuvre, $morceau);

        // Le téléphone entend le titre de 10 s à 50 s, avec du brouhaha.
        $capte = BarSimulator::record(array_slice($morceau, 10 * self::SR, 40 * self::SR), 0.0, new Rng(7));
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        $debut = new \DateTimeImmutable('2026-03-14 21:00:00', new \DateTimeZone('UTC'));
        $fp = new Fingerprinter();
        $diffusions = [];
        $premiere = null;
        for ($t = 0; $t + 12 * self::SR <= count($capte); $t += 6 * self::SR) {
            $h = $fp->fingerprint(array_slice($capte, $t, 12 * self::SR));
            $requete = [
                'lieuId' => $lieu->getId(), 'appareilId' => 'test-telephone-1',
                'capturedAt' => $debut->modify('+'.intdiv($t, self::SR).' seconds')->format(DATE_ATOM),
                'dureeSecondes' => 12, 'algoVersion' => FingerprintConfig::ALGO_VERSION,
                'hashes' => array_column($h, 0), 'offsets' => array_column($h, 1),
            ];
            $premiere ??= $requete;
            // Une fenêtre sur deux part compressée, comme le fait l'appli : le résultat doit être identique.
            [$code, $r] = $this->appel('POST', '/api/match', $agent, $requete, gzip: $t % (12 * self::SR) !== 0);
            self::assertSame(200, $code, json_encode($r));
            self::assertTrue($r['reconnu'], 'Fenêtre à '.intdiv($t, self::SR).' s : '.$r['motif']);
            self::assertSame($oeuvre->getId(), $r['oeuvre']['id']);
            $diffusions[$r['diffusion']['id']] = true;
        }
        self::assertCount(1, $diffusions, 'Des fenêtres qui se recouvrent ne comptent qu\'une diffusion');

        // Renvoi d'une fenêtre déjà traitée (file d'attente hors ligne) : pas de double comptage.
        [, $r] = $this->appel('POST', '/api/match', $agent, $premiere);
        self::assertTrue($r['dejaTraite']);

        // Corps compressé corrompu ou encodage inconnu : refus explicite, sans rien compter.
        $this->client->request('POST', '/api/match', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$agent,
            'CONTENT_TYPE' => 'application/json', 'HTTP_CONTENT_ENCODING' => 'gzip'], content: 'pas du gzip');
        self::assertResponseStatusCodeSame(400);
        $this->client->request('POST', '/api/match', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$agent,
            'CONTENT_TYPE' => 'application/json', 'HTTP_CONTENT_ENCODING' => 'br'], content: json_encode($premiere));
        self::assertResponseStatusCodeSame(415);

        // Version d'algorithme inconnue : refus explicite.
        self::assertSame(422, $this->appel('POST', '/api/match', $agent, ['algoVersion' => 999] + $premiere)[0]);

        [, $stats] = $this->appel('GET', '/api/stats/oeuvres?du=2026-03-14&au=2026-03-14', $agent);
        self::assertSame([['titre' => 'Titre témoin', 'diffusions' => 1]], array_map(
            static fn (array $s) => ['titre' => $s['titre'], 'diffusions' => $s['diffusions']], $stats));

        // Captée à 21:00 UTC, la diffusion est comptée à 22 h, heure de Libreville (APP_FUSEAU).
        [, $serie] = $this->appel('GET', '/api/stats/periode?granularite=heure&du=2026-03-14&au=2026-03-14', $agent);
        self::assertSame([['periode' => '2026-03-14T22:00:00', 'diffusions' => 1]], $serie);

        $this->client->request('GET', '/api/export/diffusions.csv?du=2026-03-14&au=2026-03-14', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$agent]);
        self::assertResponseIsSuccessful();
        $csv = $this->client->getInternalResponse()->getContent();
        self::assertStringContainsString('Titre témoin', $csv);
        self::assertStringContainsString('Bar du test', $csv);
        self::assertStringContainsString(';2026-03-14;22:00:00;', $csv, 'Heures du CSV en heure locale');
    }

    private function jeton(string $email, string $mdp): string
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => $email, 'password' => $mdp]);
        self::assertResponseIsSuccessful();

        return json_decode($this->client->getResponse()->getContent(), true)['token'];
    }

    /** @return array{0:int,1:mixed} */
    private function appel(string $methode, string $uri, ?string $jeton = null, ?array $corps = null, bool $gzip = false): array
    {
        $serveur = ['HTTP_ACCEPT' => 'application/json'];
        if ($jeton) {
            $serveur['HTTP_AUTHORIZATION'] = 'Bearer '.$jeton;
        }
        $serveur['CONTENT_TYPE'] = $methode === 'PATCH' ? 'application/merge-patch+json' : 'application/json';
        $contenu = $corps !== null ? json_encode($corps) : null;
        if ($gzip && $contenu !== null) {
            $contenu = gzencode($contenu);
            $serveur['HTTP_CONTENT_ENCODING'] = 'gzip';
        }
        $this->client->request($methode, $uri, server: $serveur, content: $contenu);
        $r = $this->client->getResponse();

        return [$r->getStatusCode(), json_decode((string) $r->getContent(), true)];
    }
}
