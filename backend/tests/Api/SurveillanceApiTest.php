<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Catalogue\IndexLocal;
use App\Surveillance\SurveillanceAppareils;
use App\TempsReel\DiffuseurMemoire;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Surveillance temps réel des appareils (signal de vie, détection des inactifs, alertes, publication Mercure)
 * et index allégé du catalogue pour la reconnaissance hors ligne. Sur la base PostgreSQL de test.
 */
#[Group('api')]
final class SurveillanceApiTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        try {
            $em->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Base de test injoignable ('.$e->getMessage().').');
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
    }

    public function testJetonLongPourLeTelephone(): void
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'agent@labrec.local', 'password' => 'agent1234'], ['HTTP_X_LABREC_CLIENT' => 'android']);
        $telephone = self::expiration(json_decode((string) $this->client->getResponse()->getContent(), true)['token']);
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'agent@labrec.local', 'password' => 'agent1234']);
        $navigateur = self::expiration(json_decode((string) $this->client->getResponse()->getContent(), true)['token']);

        self::assertEqualsWithDelta(time() + 30 * 86400, $telephone, 60, 'jeton du téléphone : 30 jours');
        self::assertEqualsWithDelta(time() + 3600, $navigateur, 60, 'jeton du backoffice : 1 h');
    }

    public function testSignalDeVieInactiviteEtAlertes(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        $admin = $this->jeton('admin@labrec.local', 'admin1234');
        [, $lieu] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Bar surveillé', 'type' => 'bar']);
        $signal = ['appareilId' => 'tel-surveille', 'ecouteActive' => true, 'lieuId' => $lieu['id'], 'batteriePct' => 80, 'enCharge' => false, 'fileAttente' => 0, 'modele' => 'Tecno Spark', 'temperatureC' => 41.26, 'reseau' => 'mobile', 'niveauMoyenDb' => -23.04];

        // Premier signal : l'appareil est créé, actif, et le démarrage est publié en temps réel.
        [$code, $r] = $this->appel('POST', '/api/appareils/signal', $agent, $signal);
        self::assertSame(200, $code, json_encode($r));
        self::assertSame('actif', $r['appareil']['etat']);
        self::assertSame(10, $r['delaiInactiviteMinutes']);
        self::assertSame(['demarre'], $this->typesPublies());
        $id = $r['appareil']['id'];
        self::assertSame(422, $this->appel('POST', '/api/appareils/signal', $agent, ['ecouteActive' => true])[0], 'appareilId obligatoire');

        // Signal récent : rien à signaler. Plus de 10 min sans signal : inactif, publié, dans la cloche.
        self::assertSame([], $this->detecter());
        $this->vieillir($id, 15);
        $evenements = $this->detecter();
        self::assertCount(1, $evenements);
        self::assertSame('inactif', $evenements[0]->getType());
        self::assertStringContainsString('aucun signal depuis 15 min', $evenements[0]->getMessage());
        self::assertSame(['inactif'], $this->typesPublies());
        self::assertSame([], $this->detecter(), 'une seule alerte par perte de signal');
        self::assertContains('appareil-inactif-', array_map(static fn ($i) => substr($i, 0, 17), $this->notifications($agent)));

        // Retour du signal, avec ce que le téléphone a gardé hors ligne pendant la coupure.
        [, $r] = $this->appel('POST', '/api/appareils/signal', $agent, ['fileAttente' => 30] + $signal);
        self::assertSame('actif', $r['appareil']['etat']);
        $publie = static::getContainer()->get(DiffuseurMemoire::class)->publications;
        self::assertSame('retabli', $publie[0]['donnees']['type']);
        self::assertStringContainsString('30 fenêtres gardées hors ligne', $publie[0]['donnees']['message']);
        self::assertSame('https://labrec.local/appareils', $publie[0]['sujet']);

        // Problème constaté par le téléphone lui-même, puis résolu.
        $this->appel('POST', '/api/appareils/signal', $agent, ['alerte' => 'Aucun son capté depuis 10 min.'] + $signal);
        self::assertSame(['alerte'], $this->typesPublies());
        self::assertContains('appareil-alerte-', array_map(static fn ($i) => substr($i, 0, 16), $this->notifications($admin)));
        $this->appel('POST', '/api/appareils/signal', $agent, $signal);
        self::assertSame(['alerte_levee'], $this->typesPublies());

        // Arrêt volontaire : pas d'alerte d'inactivité ensuite.
        [, $r] = $this->appel('POST', '/api/appareils/signal', $agent, ['ecouteActive' => false] + $signal);
        self::assertSame('arrete', $r['appareil']['etat']);
        $this->vieillir($id, 60);
        self::assertSame([], $this->detecter());

        // Historique consultable, détail de l'appareil à jour.
        [$code, $hist] = $this->appel('GET', "/api/evenements-appareils?appareil=$id", $agent);
        self::assertSame(200, $code);
        self::assertSame(['arrete', 'alerte_levee', 'alerte', 'retabli', 'inactif', 'demarre'], array_column($hist, 'type'));
        [, $appareil] = $this->appel('GET', "/api/appareils/$id", $agent);
        self::assertSame(80, $appareil['batteriePct']);
        self::assertSame([41.3, 'mobile', -23.0], [$appareil['temperatureC'], $appareil['reseau'], $appareil['niveauMoyenDb']]);
        self::assertSame('arrete', $appareil['etat']);

        // Appareil désactivé : ses signaux sont refusés.
        $this->appel('PATCH', "/api/appareils/$id", $admin, ['actif' => false]);
        self::assertSame(403, $this->appel('POST', '/api/appareils/signal', $agent, $signal)[0]);
    }

    public function testAbonnementTempsReel(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        [$code, $r] = $this->appel('POST', '/api/temps-reel/abonnement', $agent);
        self::assertSame(200, $code, json_encode($r));
        self::assertTrue($r['actif']);
        self::assertSame('/.well-known/mercure', $r['hub']);
        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertSame('mercureAuthorization', $cookie->getName());
        self::assertSame('/.well-known/mercure', $cookie->getPath());
        self::assertTrue($cookie->isHttpOnly());
        $claims = json_decode(base64_decode(strtr(explode('.', (string) $cookie->getValue())[1], '-_', '+/')), true);
        self::assertSame(['https://labrec.local/appareils'], $claims['mercure']['subscribe']);
        self::assertArrayNotHasKey('publish', $claims['mercure'], 'un abonné ne peut pas publier');
    }

    public function testIndexLocalDuCatalogue(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        $db = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $db->executeStatement("INSERT INTO oeuvre (titre, artiste, statut_indexation, nb_empreintes, duree_secondes, created_at) VALUES ('Titre indexé', 'Artiste é', 'indexee', 5, 241.6, now()), ('Sans audio', 'X', 'sans_audio', 0, null, now())");
        [$indexee, $sansAudio] = array_map('intval', $db->fetchFirstColumn('SELECT id FROM oeuvre ORDER BY id DESC LIMIT 2'));
        [$indexee, $sansAudio] = [$sansAudio, $indexee];
        // 0 et 2 sont retenus, 1 et 3 non ; trame > 65 535 écartée ; empreinte d'une œuvre non indexée écartée.
        foreach ([[2, 40, $indexee], [0, 10, $indexee], [1, 11, $indexee], [3, 12, $indexee], [0, 70000, $indexee], [0, 5, $sansAudio]] as [$h, $t, $o]) {
            $db->insert('empreinte', ['hash' => $h, 'decalage' => $t, 'oeuvre_id' => $o]);
        }

        $this->client->request('GET', '/api/catalogue/index-local', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$agent]);
        $reponse = $this->client->getResponse();
        self::assertSame(200, $reponse->getStatusCode());
        self::assertSame('gzip', $reponse->headers->get('Content-Encoding'));
        $etag = (string) $reponse->headers->get('ETag');
        $binaire = gzdecode((string) $this->client->getInternalResponse()->getContent());
        self::assertIsString($binaire);

        self::assertSame('LRIX', substr($binaire, 0, 4));
        $e = unpack('Vformat/Valgo/Vfacteur/VscoreMin', $binaire, 4) + unpack('gmarge', $binaire, 20) + unpack('VecartMax/Vtolerance/VnbOeuvres/VnbEntrees', $binaire, 24);
        self::assertSame([1, 1, 2, 8, 2.0, 45, 30, 1, 2], [$e['format'], $e['algo'], $e['facteur'], $e['scoreMin'], $e['marge'], $e['ecartMax'], $e['tolerance'], $e['nbOeuvres'], $e['nbEntrees']]);
        $p = 40;
        $o = unpack('Vid/Vduree/vlongueur', $binaire, $p);
        self::assertSame([$indexee, 242], [$o['id'], $o['duree']]);
        self::assertSame('Titre indexé', substr($binaire, $p + 10, $o['longueur']));
        $p += 10 + $o['longueur'];
        $artiste = unpack('vlongueur', $binaire, $p)['longueur'];
        self::assertSame('Artiste é', substr($binaire, $p + 2, $artiste));
        $p += 2 + $artiste;
        $entrees = [];
        for ($i = 0; $i < $e['nbEntrees']; ++$i) {
            $entrees[] = array_values(unpack('Vh/vt/vrang', $binaire, $p + 8 * $i));
        }
        self::assertSame([[0, 10, 0], [2, 40, 0]], $entrees, 'triées par hash, échantillonnées, trames sur 16 bits');
        self::assertSame(\strlen($binaire), $p + 8 * $e['nbEntrees']);

        // Catalogue inchangé : 304 ; une œuvre ajoutée à l'index change la version.
        $this->client->request('GET', '/api/catalogue/index-local', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$agent, 'HTTP_IF_NONE_MATCH' => $etag]);
        self::assertSame(304, $this->client->getResponse()->getStatusCode());
        $db->executeStatement("UPDATE oeuvre SET statut_indexation = 'indexee' WHERE id = ?", [$sansAudio]);
        $this->client->request('GET', '/api/catalogue/index-local', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$agent, 'HTTP_IF_NONE_MATCH' => $etag]);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    /** Même règle d'échantillonnage que le téléphone (voir IndexLocalTest côté Kotlin) : 1 067 des 2 211 hashes du vecteur commun. */
    public function testEchantillonnageCommunAuTelephone(): void
    {
        $hashes = array_map(static fn (string $l) => (int) explode(' ', $l)[0], file(\dirname(__DIR__, 3).'/docs/test-vectors/query-hashes.txt', \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES));
        self::assertCount(2211, $hashes);
        self::assertSame(1067, \count(array_filter($hashes, static fn (int $h) => IndexLocal::retenu($h))));
        self::assertSame(8, IndexLocal::scoreMinLocal(15));
    }

    /** @return list<string> types publiés par la dernière requête */
    private function typesPublies(): array
    {
        return array_map(static fn (array $p) => $p['donnees']['type'], static::getContainer()->get(DiffuseurMemoire::class)->publications);
    }

    /** @return list<\App\Entity\EvenementAppareil> */
    private function detecter(): array
    {
        $c = static::getContainer();
        $c->get(EntityManagerInterface::class)->clear();

        return $c->get(SurveillanceAppareils::class)->detecterInactifs(new \DateTimeImmutable());
    }

    private function vieillir(int $id, int $minutes): void
    {
        static::getContainer()->get(EntityManagerInterface::class)->getConnection()
            ->executeStatement("UPDATE appareil SET dernier_signal = now() AT TIME ZONE 'UTC' - make_interval(mins => ?) WHERE id = ?", [$minutes, $id]);
    }

    /** @return list<string> identifiants des notifications de la cloche */
    private function notifications(string $jeton): array
    {
        return array_column($this->appel('GET', '/api/notifications', $jeton)[1]['notifications'], 'id');
    }

    private static function expiration(string $jwt): int
    {
        return (int) json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true)['exp'];
    }

    private function jeton(string $email, string $mdp): string
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => $email, 'password' => $mdp]);

        return json_decode((string) $this->client->getResponse()->getContent(), true)['token'];
    }

    /** @return array{0:int,1:mixed} */
    private function appel(string $methode, string $uri, ?string $jeton = null, ?array $corps = null): array
    {
        $serveur = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => $methode === 'PATCH' ? 'application/merge-patch+json' : 'application/json'];
        if ($jeton) {
            $serveur['HTTP_AUTHORIZATION'] = 'Bearer '.$jeton;
        }
        $this->client->request($methode, $uri, server: $serveur, content: $corps !== null ? json_encode($corps) : null);
        $r = $this->client->getResponse();

        return [$r->getStatusCode(), json_decode((string) $r->getContent(), true)];
    }
}
