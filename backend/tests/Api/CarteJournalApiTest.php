<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Statistiques\CarteLieux;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Carte du tableau de bord (diffusions, impayés, téléphones par lieu) et critères du journal des diffusions
 * (filtres, tris, export CSV cohérent). Sur la base PostgreSQL de test.
 */
#[Group('api')]
final class CarteJournalApiTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $db;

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
        $this->db = $em->getConnection();
    }

    public function testCarteDesLieux(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        [$komo, $ogooue, $sansGps] = $this->lieux();
        [$o1] = $this->oeuvres();
        $this->diffusion($o1, $komo, '2026-11-10 20:00:00', 200, 0.9, 5);
        $this->diffusion($o1, $komo, '2026-11-11 20:00:00', 200, 0.9, 5);
        $this->diffusion($o1, $ogooue, '2026-11-12 20:00:00', 200, 0.9, 1); // isolée : pas comptée

        // Impayés : un avis émis en partie payé et un en retard au Komo, un avis payé à l'Ogooué.
        $this->avis($komo, '2026-09-01', 'en_retard', 30000_00, 0, 0);
        $this->avis($komo, '2026-10-01', 'paye_partiellement', 20000_00, 1000_00, 5000_00);
        $this->avis($ogooue, '2026-10-01', 'paye', 15000_00, 0, 15000_00);

        // Téléphones : un en écoute et un inactif au Komo, un arrêté à l'Ogooué.
        $this->appareil('t1', $komo, 'inactif');
        $this->appareil('t2', $komo, 'actif');
        $this->appareil('t3', $ogooue, 'arrete');

        [$code, $c] = $this->appel('GET', '/api/stats/carte?du=2026-11-01&au=2026-11-30&lieu='.$komo, $agent);
        self::assertSame(200, $code, json_encode($c));
        self::assertTrue($c['couvertureCalculee']);
        $parId = array_column($c['lieux'], null, 'id');
        self::assertCount(3, $parId, 'le filtre « lieu » ne masque pas les autres lieux');

        $k = $parId[$komo];
        self::assertSame(2, $k['diffusions']);
        self::assertSame(46000.0, (float) $k['redevance']['reste'], '30 000 + (20 000 + 1 000 − 5 000)');
        self::assertSame(2, $k['redevance']['nbImpayes']);
        self::assertSame(1, $k['redevance']['nbRetard']);
        self::assertSame('paye_partiellement', $k['redevance']['dernierAvis']['statut']);
        self::assertSame('actif', $k['etatTelephone'], 'un téléphone en écoute suffit');
        self::assertCount(2, $k['appareils']);

        $o = $parId[$ogooue];
        self::assertSame(0, $o['diffusions'], 'diffusion isolée non comptée');
        self::assertSame(0.0, (float) $o['redevance']['reste']);
        self::assertSame('paye', $o['redevance']['dernierAvis']['statut']);
        self::assertSame('arrete', $o['etatTelephone']);

        $s = $parId[$sansGps];
        self::assertNull($s['latitude'], 'lieu sans coordonnées signalé');
        self::assertSame('aucun', $s['etatTelephone']);
        self::assertNull($s['redevance']['dernierAvis']);

        // Au-delà de 92 jours, pas de couverture ; règle d'état partagée avec le backoffice.
        self::assertFalse($this->appel('GET', '/api/stats/carte?du=2026-01-01&au=2026-11-30', $agent)[1]['couvertureCalculee']);
        self::assertSame('inactif', CarteLieux::etatGlobal([['etat' => 'arrete'], ['etat' => 'inactif']]));
        self::assertSame('inconnu', CarteLieux::etatGlobal([['etat' => 'inconnu']]));
        self::assertSame(401, $this->appel('GET', '/api/stats/carte', null)[0]);
    }

    public function testFiltresTrisEtExportDuJournal(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        [$komo, $ogooue] = $this->lieux();
        [$o1, $o2] = $this->oeuvres();
        $tel = $this->appareil('tj', $komo, 'actif');
        $this->diffusion($o1, $komo, '2026-11-10 20:00:00', 240, 0.97, 8, $tel);
        $this->diffusion($o2, $komo, '2026-11-10 21:00:00', 40, 0.62, 3);
        $this->diffusion($o2, $ogooue, '2026-11-10 22:00:00', 400, 0.85, 12);
        $this->diffusion($o1, $ogooue, '2026-11-10 23:00:00', 15, 0.5, 1); // isolée

        $ids = fn (string $q): array => array_column($this->appel('GET', '/api/diffusions?'.$q, $agent)[1], 'dureeSecondes');

        self::assertSame([15, 400, 40, 240], $ids(''), 'par défaut : les plus récentes d\'abord');
        self::assertSame([400, 240, 40, 15], $ids('order[dureeSecondes]=desc'));
        self::assertSame([400, 240], $ids('dureeSecondes[gte]=60&order[dureeSecondes]=desc'));
        self::assertSame([240, 400], $ids('scoreConfiance[gte]=0.8&order[debut]=asc'));
        self::assertSame([400, 40, 240], $ids('nbDetections[gte]=2'), 'comptées seulement');
        self::assertSame([15, 400], $ids('lieu.type=boite_de_nuit'));
        self::assertSame([15, 400], $ids('lieu.ville=port'), 'ville : partielle, sans casse');
        self::assertSame([40, 240], $ids('lieu.ville=LIBRE'));
        self::assertSame([15, 240], $ids('oeuvre.artiste=egni'));
        self::assertSame([240], $ids('appareil='.$tel));
        $titres = array_map(static fn ($d) => $d['oeuvre']['titre'], $this->appel('GET', '/api/diffusions?order[oeuvre.titre]=asc&order[debut]=asc', $agent)[1]);
        self::assertSame(['Emeno', 'Emeno', 'Lambaréné', 'Lambaréné'], $titres);
        $lieux = array_map(static fn ($d) => $d['lieu']['nom'], $this->appel('GET', '/api/diffusions?order[lieu.nom]=desc', $agent)[1]);
        self::assertSame('Night-club L\'Ogooué', $lieux[0]);

        // L'export applique les mêmes critères (et, comme les rapports, seulement les diffusions comptées).
        $csv = $this->csv('/api/export/diffusions.csv?du=2026-11-10&au=2026-11-11&artiste=Egni&confianceMin=0.8', $agent);
        self::assertCount(1, $csv, implode("\n", $csv));
        self::assertStringContainsString('Lambaréné', $csv[0]);
        self::assertStringContainsString(';240;', $csv[0]);
        self::assertCount(1, $this->csv('/api/export/diffusions.csv?type=bar&dureeMin=100', $agent));
        self::assertCount(1, $this->csv('/api/export/diffusions.csv?ville=port', $agent), 'la diffusion isolée reste exclue');
        self::assertCount(1, $this->csv('/api/export/diffusions.csv?appareil='.$tel, $agent));
        self::assertCount(0, $this->csv('/api/export/diffusions.csv?ville=%25', $agent), '« % » est cherché tel quel, pas comme joker');
    }

    public function testHeuresDePointeEtRevenusDUneOeuvre(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        [$komo, $ogooue] = $this->lieux();
        [$o1, $o2] = $this->oeuvres();
        // Mardi 10/11 : 20 h 10 et 20 h 40 UTC (21 h à Libreville), 23 h 30 UTC (mercredi 0 h 30 à Libreville).
        $this->diffusion($o1, $komo, '2026-11-10 20:10:00', 200, 0.9, 5);
        $this->diffusion($o2, $komo, '2026-11-10 20:40:00', 200, 0.9, 5);
        $this->diffusion($o1, $komo, '2026-11-10 23:30:00', 200, 0.9, 5);
        $this->diffusion($o1, $komo, '2026-11-10 21:00:00', 200, 0.9, 1); // isolée : pas comptée
        $this->diffusion($o1, $ogooue, '2026-11-10 20:00:00', 200, 0.9, 5);

        [$code, $h] = $this->appel('GET', "/api/stats/heures?du=2026-11-01&au=2026-11-30&lieu=$komo", $agent);
        self::assertSame(200, $code);
        self::assertSame([['jour' => 2, 'heure' => 21, 'diffusions' => 2], ['jour' => 3, 'heure' => 0, 'diffusions' => 1]], $h);
        self::assertCount(1, $this->appel('GET', "/api/stats/heures?du=2026-11-01&au=2026-11-30&oeuvre=$o2", $agent)[1]);
        self::assertSame(401, $this->appel('GET', '/api/stats/heures', null)[0]);

        // Revenus : seules les répartitions validées comptent ; la part sans ayant droit est « en attente ».
        $this->db->executeStatement("INSERT INTO ayant_droit (nom, nature, actif, created_at) VALUES ('Serge Egniga', 'personne', true, now())");
        $ad = (int) $this->db->lastInsertId();
        $rep = function (string $statut, string $du, ?string $validee): int {
            $this->db->executeStatement(
                "INSERT INTO repartition (encaisse_du, encaisse_au, statut, nb_paiements, montant_collecte_centimes, frais_gestion_pct, frais_gestion_centimes, montant_net_centimes, montant_attente_centimes, reprise_attente_centimes, devise, created_at, validee_le)
                 VALUES (:du, (:du)::date + 29, :s, 1, 0, 0, 0, 0, 0, 0, 'XAF', now(), :v)",
                ['du' => $du, 's' => $statut, 'v' => $validee],
            );

            return (int) $this->db->lastInsertId();
        };
        $ligne = fn (int $r, int $o, ?int $a, ?string $role, int $centimes) => $this->db->executeStatement(
            "INSERT INTO repartition_ligne (repartition_id, oeuvre_id, ayant_droit_id, role, origine, nb_diffusions, montant_centimes) VALUES (:r, :o, :a, :role, 'lieu', 3, :m)",
            ['r' => $r, 'o' => $o, 'a' => $a, 'role' => $role, 'm' => $centimes],
        );
        $sept = $rep('validee', '2026-09-01', '2026-10-05 10:00:00');
        $oct = $rep('validee', '2026-10-01', '2026-11-05 10:00:00');
        $nov = $rep('brouillon', '2026-11-01', null);
        $ligne($sept, $o1, $ad, 'auteur', 600000);
        $ligne($oct, $o1, $ad, 'auteur', 400000);
        $ligne($oct, $o1, null, null, 150000);
        $ligne($oct, $o2, $ad, 'auteur', 999900);
        $ligne($nov, $o1, $ad, 'auteur', 70000);

        [$code, $r] = $this->appel('GET', "/api/oeuvres/$o1/revenus", $agent);
        self::assertSame(200, $code, json_encode($r));
        self::assertEquals(11500, $r['total']);
        self::assertEquals(1500, $r['attente']);
        self::assertEquals(700, $r['brouillon']);
        self::assertSame('Serge Egniga', $r['parAyantDroit'][0]['ayantDroit']['nom']);
        self::assertEquals(10000, $r['parAyantDroit'][0]['montant']);
        self::assertNull($r['parAyantDroit'][1]['ayantDroit']);
        self::assertSame(['2026-10-01', '2026-09-01'], array_column($r['parRepartition'], 'encaisseDu'));
        self::assertEquals([5500, 6000], array_column($r['parRepartition'], 'montant'));
        self::assertSame(404, $this->appel('GET', '/api/oeuvres/999999/revenus', $agent)[0]);
        self::assertSame(401, $this->appel('GET', "/api/oeuvres/$o1/revenus", null)[0]);
    }

    /** @return array{0:int,1:int,2:int} Komo (bar, Libreville), Ogooué (boîte de nuit, Port-Gentil), lieu sans GPS */
    private function lieux(): array
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        $ids = [];
        foreach ([
            ['nom' => 'Bar Le Komo', 'type' => 'bar', 'ville' => 'Libreville', 'latitude' => 0.39, 'longitude' => 9.45],
            ['nom' => 'Night-club L\'Ogooué', 'type' => 'boite_de_nuit', 'ville' => 'Port-Gentil', 'latitude' => -0.72, 'longitude' => 8.78],
            ['nom' => 'Maquis sans GPS', 'type' => 'maquis', 'ville' => 'Libreville'],
        ] as $l) {
            [$code, $r] = $this->appel('POST', '/api/lieux', $agent, $l);
            self::assertSame(201, $code, json_encode($r));
            $ids[] = $r['id'];
        }

        return $ids;
    }

    /** @return array{0:int,1:int} « Lambaréné » (Serge Egniga) et « Emeno » (Makaya Madingo) */
    private function oeuvres(): array
    {
        $this->db->executeStatement("INSERT INTO oeuvre (titre, artiste, statut_indexation, nb_empreintes, created_at) VALUES ('Lambaréné', 'Serge Egniga', 'sans_audio', 0, now()), ('Emeno', 'Makaya Madingo', 'sans_audio', 0, now())");
        $ids = $this->db->fetchFirstColumn("SELECT id FROM oeuvre WHERE titre IN ('Lambaréné', 'Emeno') ORDER BY titre DESC");

        return [(int) $ids[0], (int) $ids[1]];
    }

    private function diffusion(int $oeuvre, int $lieu, string $debutUtc, int $duree, float $confiance, int $detections, ?int $appareil = null): void
    {
        $debut = new \DateTimeImmutable($debutUtc);
        $this->db->insert('diffusion', [
            'oeuvre_id' => $oeuvre, 'lieu_id' => $lieu, 'appareil_id' => $appareil, 'debut' => $debut->format('Y-m-d H:i:s'),
            'fin' => $debut->modify("+$duree seconds")->format('Y-m-d H:i:s'), 'duree_secondes' => $duree, 'score_confiance' => $confiance,
            'score_max' => 40, 'nb_detections' => $detections, 'created_at' => $debut->format('Y-m-d H:i:s'),
        ]);
    }

    private function avis(int $lieu, string $debut, string $statut, int $totalCentimes, int $penalitesCentimes, int $payeCentimes): void
    {
        $version = $this->db->fetchOne('SELECT id FROM bareme_version ORDER BY id LIMIT 1');
        if ($version === false) {
            $admin = $this->jeton('admin@labrec.local', 'admin1234');
            [$code, $b] = $this->appel('POST', '/api/baremes', $admin, ['code' => 'TEST', 'nom' => 'Barème de test', 'version' => [
                'validDu' => '2026-01-01', 'typesEtablissement' => ['autre'], 'modeCalcul' => 'forfait', 'montantForfait' => 1000,
            ]]);
            self::assertSame(201, $code, json_encode($b));
            $version = $this->db->fetchOne('SELECT id FROM bareme_version ORDER BY id LIMIT 1');
        }
        $fin = (new \DateTimeImmutable($debut))->modify('last day of this month')->format('Y-m-d');
        $this->db->insert('avis_redevance', [
            'numero' => 'T-'.$lieu.'-'.$debut, 'periodicite' => 'mensuelle', 'periode_debut' => $debut, 'periode_fin' => $fin, 'statut' => $statut,
            'nb_diffusions' => 0, 'montant_base_centimes' => $totalCentimes, 'montant_total_centimes' => $totalCentimes,
            'penalites_centimes' => $penalitesCentimes, 'montant_paye_centimes' => $payeCentimes, 'devise' => 'XAF',
            'detail' => '[]', 'lieu_snapshot' => '{}', 'calcule_le' => '2026-11-01 00:00:00', 'created_at' => '2026-11-01 00:00:00',
            'lieu_id' => $lieu, 'bareme_version_id' => $version,
        ]);
    }

    private function appareil(string $identifiant, int $lieu, string $etat): int
    {
        $this->db->insert('appareil', [
            'identifiant' => $identifiant, 'nom' => 'Téléphone '.$identifiant, 'actif' => true, 'lieu_id' => $lieu, 'etat' => $etat,
            'dernier_signal' => '2026-11-30 12:00:00', 'created_at' => '2026-11-01 00:00:00',
        ], ['actif' => \Doctrine\DBAL\ParameterType::BOOLEAN]);

        return (int) $this->db->lastInsertId();
    }

    /** @return list<string> lignes de données (sans BOM ni en-tête) */
    private function csv(string $uri, string $jeton): array
    {
        $this->client->request('GET', $uri, server: ['HTTP_AUTHORIZATION' => 'Bearer '.$jeton]);
        $r = $this->client->getResponse();
        self::assertSame(200, $r->getStatusCode());
        $lignes = array_values(array_filter(explode("\n", trim((string) $this->client->getInternalResponse()->getContent()))));

        return \array_slice($lignes, 1);
    }

    private function jeton(string $email, string $mdp): string
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => $email, 'password' => $mdp]);

        return json_decode((string) $this->client->getResponse()->getContent(), true)['token'];
    }

    /** @return array{0:int,1:mixed} */
    private function appel(string $methode, string $uri, ?string $jeton = null, ?array $corps = null): array
    {
        $serveur = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if ($jeton) {
            $serveur['HTTP_AUTHORIZATION'] = 'Bearer '.$jeton;
        }
        $this->client->request($methode, $uri, server: $serveur, content: $corps !== null ? json_encode($corps) : null);
        $r = $this->client->getResponse();

        return [$r->getStatusCode(), json_decode((string) $r->getContent(), true)];
    }
}
