<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/** Listes gérées par l'administrateur (catégories de lieu, genres, langues) et leur usage par les fiches. */
#[Group('api')]
final class ReferentielApiTest extends WebTestCase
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

    public function testCategoriesDeLieu(): void
    {
        $admin = $this->jeton('admin@labrec.local', 'admin1234');
        $agent = $this->jeton('agent@labrec.local', 'agent1234');

        // Les catégories historiques sont reprises par la migration, dans l'ordre.
        [$code, $liste] = $this->appel('GET', '/api/referentiels?type=categorie_lieu', $agent);
        self::assertSame(200, $code);
        self::assertSame(['A', 'B', 'C'], array_column($liste, 'code'));
        self::assertSame('Catégorie A', $liste[0]['libelle']);

        // Seul l'administrateur gère les listes ; code unique par liste, type connu, format contrôlé.
        $d = ['type' => 'categorie_lieu', 'code' => 'D', 'libelle' => 'Catégorie D', 'ordre' => 4];
        self::assertSame(403, $this->appel('POST', '/api/referentiels', $agent, $d)[0]);
        [$code, $creee] = $this->appel('POST', '/api/referentiels', $admin, $d);
        self::assertSame(201, $code, json_encode($creee));
        self::assertSame(422, $this->appel('POST', '/api/referentiels', $admin, $d)[0], 'doublon');
        self::assertSame(422, $this->appel('POST', '/api/referentiels', $admin, ['type' => 'inconnu'] + $d)[0]);
        self::assertSame(422, $this->appel('POST', '/api/referentiels', $admin, ['code' => 'é d'] + $d)[0]);

        // Le code ne change pas après création (les fiches le stockent) ; le libellé, si.
        [$code, $maj] = $this->appel('PATCH', '/api/referentiels/'.$creee['id'], $admin, ['code' => 'Z', 'libelle' => 'Catégorie D (plein air)']);
        self::assertSame(200, $code);
        self::assertSame('D', $maj['code']);
        self::assertSame('Catégorie D (plein air)', $maj['libelle']);

        // Un lieu n'accepte qu'un code de la liste.
        [$code, $lieu] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Terrasse', 'type' => 'bar', 'categorie' => 'D']);
        self::assertSame(201, $code, json_encode($lieu));
        [$code, $err] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Autre', 'type' => 'bar', 'categorie' => 'X']);
        self::assertSame(422, $code);
        self::assertStringContainsString('catégories de lieu', json_encode($err, \JSON_UNESCAPED_UNICODE));

        // Utilisée : pas de suppression, on désactive ; elle reste valable pour les fiches qui l'ont.
        [$code, $refus] = $this->appel('DELETE', '/api/referentiels/'.$creee['id'], $admin);
        self::assertSame(409, $code);
        self::assertStringContainsString('désactivez', $refus['detail'] ?? '');
        self::assertSame(200, $this->appel('PATCH', '/api/referentiels/'.$creee['id'], $admin, ['actif' => false])[0]);
        self::assertSame(['A', 'B', 'C'], array_column($this->appel('GET', '/api/referentiels?type=categorie_lieu&actif=true', $agent)[1], 'code'));
        self::assertSame(200, $this->appel('PATCH', '/api/lieux/'.$lieu['id'], $agent, ['nom' => 'Terrasse du port'])[0]);
        $refs = $this->appel('GET', '/api/redevances/references', $agent)[1];
        self::assertSame(['A', 'B', 'C'], array_column($refs['categories'], 'code'), 'le barème ne propose que les catégories actives');

        // Jamais utilisée (saisie par erreur) : suppression normale.
        $e = $this->appel('POST', '/api/referentiels', $admin, ['code' => 'E', 'libelle' => 'Erreur'] + $d)[1];
        self::assertSame(204, $this->appel('DELETE', '/api/referentiels/'.$e['id'], $admin)[0]);
        self::assertSame(401, $this->appel('GET', '/api/referentiels', null)[0]);
    }

    public function testVillesEtQuartiers(): void
    {
        $admin = $this->jeton('admin@labrec.local', 'admin1234');
        $agent = $this->jeton('agent@labrec.local', 'agent1234');

        // Liste de départ : principales villes du Gabon.
        $villes = array_column($this->appel('GET', '/api/referentiels?type=ville', $agent)[1], 'libelle', 'code');
        self::assertSame('Libreville', $villes['LBV']);
        self::assertSame('Port-Gentil', $villes['POG']);

        // La ville d'un lieu doit figurer dans la liste ; le quartier reste libre.
        $creer = function (array $l) use ($agent): array {
            [$code, $r] = $this->appel('POST', '/api/lieux', $agent, $l + ['type' => 'bar']);
            self::assertSame(201, $code, json_encode($r));

            return $r;
        };
        $komo = $creer(['nom' => 'Bar Q1', 'ville' => 'Libreville', 'quartier' => 'Louis', 'adresse' => "Boulevard de l'Indépendance\nface à la pharmacie"]);
        self::assertStringContainsString("\n", $komo['adresse'], 'Adresse sur plusieurs lignes');
        $creer(['nom' => 'Bar Q2', 'ville' => 'Libreville', 'quartier' => 'Louis']);
        $creer(['nom' => 'Bar Q3', 'ville' => 'Libreville', 'quartier' => 'Glass']);
        $creer(['nom' => 'Bar Q4', 'ville' => 'Port-Gentil', 'quartier' => 'Grand Village']);
        [$code, $err] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Bar X', 'type' => 'bar', 'ville' => 'Atlantis']);
        self::assertSame(422, $code);
        self::assertStringContainsString('liste des villes', json_encode($err, JSON_UNESCAPED_UNICODE));
        self::assertSame(422, $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Bar X', 'type' => 'bar', 'adresse' => str_repeat('a', 256)])[0]);

        // Suggestions de quartiers : déjà saisis, les plus fréquents d'abord, filtrables par ville.
        [$code, $q] = $this->appel('GET', '/api/quartiers?ville=Libreville', $agent);
        self::assertSame(200, $code);
        self::assertSame([['quartier' => 'Louis', 'nbLieux' => 2], ['quartier' => 'Glass', 'nbLieux' => 1]], $q);
        self::assertContains('Grand Village', array_column($this->appel('GET', '/api/quartiers', $agent)[1], 'quartier'));
        self::assertSame(401, $this->appel('GET', '/api/quartiers', null)[0]);

        // Une ville utilisée ne se supprime pas ; la renommer renomme celle de ses lieux.
        $pog = array_values(array_filter($this->appel('GET', '/api/referentiels?type=ville', $agent)[1], static fn ($r) => $r['code'] === 'POG'))[0];
        self::assertSame(409, $this->appel('DELETE', '/api/referentiels/'.$pog['id'], $admin)[0]);
        self::assertSame(200, $this->appel('PATCH', '/api/referentiels/'.$pog['id'], $admin, ['libelle' => 'Port-Gentil (Ogooué-Maritime)'])[0]);
        self::assertSame([['quartier' => 'Grand Village', 'nbLieux' => 1]], $this->appel('GET', '/api/quartiers?ville='.rawurlencode('Port-Gentil (Ogooué-Maritime)'), $agent)[1]);
        self::assertSame(200, $this->appel('PATCH', '/api/referentiels/'.$pog['id'], $admin, ['libelle' => 'Port-Gentil'])[0]);
    }

    public function testCategorisationDesOeuvres(): void
    {
        $admin = $this->jeton('admin@labrec.local', 'admin1234');
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        $db = static::getContainer()->get(EntityManagerInterface::class)->getConnection();

        // Listes de départ : genres et langues, modifiables par l'administrateur.
        $genres = array_column($this->appel('GET', '/api/referentiels?type=genre_musical', $agent)[1], 'libelle', 'code');
        self::assertSame('Rumba / Soukous', $genres['rumba']);
        self::assertArrayHasKey('fang', array_column($this->appel('GET', '/api/referentiels?type=langue', $agent)[1], 'libelle', 'code'));

        $creer = function (array $o) use ($admin): array {
            [$code, $r] = $this->appel('POST', '/api/oeuvres', $admin, $o);
            self::assertSame(201, $code, json_encode($r));

            return $r;
        };
        $national = $creer(['titre' => 'Nkoume', 'artiste' => 'Orchestre local', 'origine' => 'national', 'genre' => 'rumba', 'langue' => 'fang']);
        $etranger = $creer(['titre' => 'Far Away', 'artiste' => 'Band', 'origine' => 'etranger', 'genre' => 'afrobeats', 'langue' => 'en']);
        $inconnue = $creer(['titre' => 'Sans fiche', 'artiste' => 'Anonyme']);
        self::assertSame('national', $national['origine']);
        self::assertNull($inconnue['genre']);
        self::assertSame(422, $this->appel('POST', '/api/oeuvres', $admin, ['titre' => 'X', 'artiste' => 'Y', 'genre' => 'polka'])[0]);
        self::assertSame(422, $this->appel('POST', '/api/oeuvres', $admin, ['titre' => 'X', 'artiste' => 'Y', 'origine' => 'ailleurs'])[0]);
        self::assertSame([$national['id']], array_column($this->appel('GET', '/api/oeuvres?origine=national', $agent)[1], 'id'));
        self::assertSame([$etranger['id']], array_column($this->appel('GET', '/api/oeuvres?genre=afrobeats', $agent)[1], 'id'));

        [, $lieu] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Bar test', 'type' => 'bar']);
        foreach ([[$national, 3], [$etranger, 1], [$inconnue, 1]] as [$o, $n]) {
            for ($i = 0; $i < $n; ++$i) {
                $debut = (new \DateTimeImmutable('2026-11-10 20:00:00'))->modify("+$i hours")->modify('+'.$o['id'].' minutes');
                $db->insert('diffusion', [
                    'oeuvre_id' => $o['id'], 'lieu_id' => $lieu['id'], 'debut' => $debut->format('Y-m-d H:i:s'),
                    'fin' => $debut->modify('+200 seconds')->format('Y-m-d H:i:s'), 'duree_secondes' => 200, 'score_confiance' => 0.9,
                    'score_max' => 40, 'nb_detections' => 5, 'created_at' => $debut->format('Y-m-d H:i:s'),
                ]);
            }
        }

        // Répertoire diffusé : origine, genres et langues des diffusions comptées.
        [$code, $rep] = $this->appel('GET', '/api/stats/repertoire?du=2026-11-01&au=2026-11-30', $agent);
        self::assertSame(200, $code, json_encode($rep));
        self::assertSame([['origine' => 'national', 'diffusions' => 3], ['origine' => 'etranger', 'diffusions' => 1], ['origine' => null, 'diffusions' => 1]], $rep['origines']);
        self::assertSame(['code' => 'rumba', 'libelle' => 'Rumba / Soukous', 'diffusions' => 3], $rep['genres'][0]);
        self::assertSame('Fang', $rep['langues'][0]['libelle']);

        // Journal et export filtrés de la même façon.
        self::assertCount(3, $this->appel('GET', '/api/diffusions?oeuvre.origine=national', $agent)[1]);
        self::assertCount(1, $this->appel('GET', '/api/diffusions?oeuvre.genre=afrobeats', $agent)[1]);
        $this->client->request('GET', '/api/export/diffusions.csv?du=2026-11-01&au=2026-11-30&genre=rumba', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$agent]);
        $csv = array_values(array_filter(explode("\n", (string) $this->client->getInternalResponse()->getContent())));
        self::assertCount(4, $csv, 'en-tête + 3 diffusions');
        self::assertStringContainsString('origine;genre;langue', $csv[0]);
        self::assertStringContainsString(';national;"Rumba / Soukous";Fang;', $csv[1]);

        // Un genre utilisé par une œuvre ne se supprime pas.
        $rumba = array_values(array_filter($this->appel('GET', '/api/referentiels?type=genre_musical', $agent)[1], static fn ($r) => $r['code'] === 'rumba'))[0];
        self::assertSame(409, $this->appel('DELETE', '/api/referentiels/'.$rumba['id'], $admin)[0]);
    }

    public function testRechercheServeur(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        $codes = fn (string $uri): array => array_column($this->appel('GET', $uri, $agent)[1], 'code');

        // Sans accents ni majuscules, sur le libellé ou le code ; chaque mot doit être trouvé.
        self::assertContains('myene', $codes('/api/referentiels?type=langue&q=MYENE'));
        self::assertSame(['rumba'], $codes('/api/referentiels?type=genre_musical&q=rumba%20sou'));
        self::assertSame([], $codes('/api/referentiels?type=genre_musical&q=rumba%20jazz'));
        self::assertContains('POG', $codes('/api/referentiels?type=ville&q=pog'));
        self::assertContains('LAMBARENE', $codes('/api/referentiels?type=ville&q=lambarene'));
        // « % » et « _ » sont cherchés tels quels, pas comme jokers SQL.
        self::assertSame([], $codes('/api/referentiels?type=langue&q=%25'));
        self::assertSame([], $codes('/api/referentiels?type=langue&q=_'));

        // Même filtre sur les lieux, les œuvres et les ayants droit.
        $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Chez Éloïse', 'type' => 'bar', 'ville' => 'Libreville', 'quartier' => 'Nzeng-Ayong']);
        $noms = fn (string $uri): array => array_column($this->appel('GET', $uri, $agent)[1], 'nom');
        self::assertSame(['Chez Éloïse'], $noms('/api/lieux?q=eloise'));
        self::assertSame(['Chez Éloïse'], $noms('/api/lieux?q=chez%20nzeng'));
        self::assertSame(200, $this->appel('GET', '/api/oeuvres?q=x', $agent)[0]);
        self::assertSame(200, $this->appel('GET', '/api/ayants_droit?q=x', $agent)[0]);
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
