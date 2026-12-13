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

/**
 * Module redevances de bout en bout, par l'API : barème et versions, simulateur, génération et émission d'un avis,
 * paiements, clés de répartition, répartition des encaissements, droits par rôle et journal d'audit.
 * Sur la base PostgreSQL de test (ignoré si elle est injoignable).
 */
#[Group('api')]
final class RedevancesApiTest extends WebTestCase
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

    public function testCycleCompletDUneRedevance(): void
    {
        $admin = $this->jeton('admin@labrec.local', 'admin1234');
        $agent = $this->jeton('agent@labrec.local', 'agent1234');

        // ── Barème selon des critères, créé par l'admin (l'agent n'en a pas le droit)
        $bareme = [
            'code' => 'DEBITS', 'nom' => 'Débits de boissons',
            'version' => [
                'validDu' => '2026-01-01', 'typesEtablissement' => ['bar', 'maquis'], 'modeCalcul' => 'criteres', 'periodicite' => 'mensuelle',
                'tranches' => [
                    ['critere' => 'surface_m2', 'borneMax' => 80, 'montant' => 20000],
                    ['critere' => 'surface_m2', 'borneMin' => 81, 'montant' => 35000],
                    ['critere' => 'zone', 'valeur' => 'Louis', 'coefficient' => 1.2],
                ],
                'coefficients' => [['libelle' => 'Live', 'sens' => 'majoration', 'tauxPct' => 25, 'condition' => 'musique_live']],
            ],
        ];
        self::assertSame(403, $this->appel('POST', '/api/baremes', $agent, $bareme)[0]);
        [$code, $b] = $this->appel('POST', '/api/baremes', $admin, $bareme);
        self::assertSame(201, $code, json_encode($b));
        $baremeId = $b['id'];

        // Règles de version : début de période, pas de chevauchement de types entre barèmes actifs.
        [$code, $err] = $this->appel('POST', "/api/baremes/$baremeId/versions", $admin, ['validDu' => '2026-11-15'] + $bareme['version']);
        self::assertSame(422, $code);
        self::assertStringContainsString('premier jour', $err['detail']);
        [$code, $err] = $this->appel('POST', '/api/baremes', $admin, ['code' => 'AUTRE', 'nom' => 'Autre', 'version' => ['validDu' => '2026-01-01', 'typesEtablissement' => ['bar'], 'modeCalcul' => 'forfait', 'montantForfait' => 1000]]);
        self::assertSame(422, $code);
        self::assertStringContainsString('déjà couvert', $err['detail']);
        // … règle aussi tenue à la réactivation d'un barème.
        self::assertSame(200, $this->appel('PATCH', "/api/baremes/$baremeId", $admin, ['actif' => false])[0]);
        [$code, $autre] = $this->appel('POST', '/api/baremes', $admin, ['code' => 'AUTRE', 'nom' => 'Autre', 'version' => ['validDu' => '2026-01-01', 'typesEtablissement' => ['bar'], 'modeCalcul' => 'forfait', 'montantForfait' => 1000]]);
        self::assertSame(201, $code, json_encode($autre));
        [$code, $err] = $this->appel('PATCH', "/api/baremes/$baremeId", $admin, ['actif' => true]);
        self::assertSame(422, $code);
        self::assertStringContainsString('Autre', $err['detail']);
        self::assertSame(200, $this->appel('PATCH', "/api/baremes/{$autre['id']}", $admin, ['actif' => false])[0]);
        self::assertSame(200, $this->appel('PATCH', "/api/baremes/$baremeId", $admin, ['actif' => true])[0]);

        // ── Lieu (caractéristiques) et diffusions d'octobre 2026
        [$code, $lieu] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Bar test', 'type' => 'bar', 'ville' => 'Libreville', 'quartier' => 'Louis', 'surfaceM2' => 95, 'musiqueLive' => true]);
        self::assertSame(201, $code, json_encode($lieu));
        [$o1, $o2] = $this->diffusions($lieu['id'], 3, '2026-10-12 20:00:00');

        // Simulateur : 35 000 × 1,2 = 42 000, + 25 % de 42 000 = 52 500.
        [$code, $sim] = $this->appel('POST', '/api/redevances/simuler', $agent, ['lieu' => $lieu['id'], 'date' => '2026-10-20']);
        self::assertSame(200, $code, json_encode($sim));
        self::assertSame(52500, (int) $sim['total']);
        self::assertSame(3, $sim['nbDiffusions']);
        // … avec une hypothèse : 60 m², sans live → 20 000 × 1,2 = 24 000.
        [, $sim] = $this->appel('POST', '/api/redevances/simuler', $agent, ['lieu' => $lieu['id'], 'date' => '2026-10-20', 'caracteristiques' => ['surfaceM2' => 60, 'musiqueLive' => false]]);
        self::assertSame(24000, (int) $sim['total']);

        // ── Nouvelle version au 1er novembre (les avis d'octobre resteront calculés sur la v1)
        [$code, $b] = $this->appel('POST', "/api/baremes/$baremeId/versions", $admin, ['validDu' => '2026-11-01'] + $bareme['version']);
        self::assertSame(201, $code, json_encode($b));
        self::assertCount(2, $b['versions']);
        self::assertSame('2026-10-31', substr($b['versions'][1]['validAu'], 0, 10), 'la v1 est close la veille');

        // ── Génération (admin) et émission
        self::assertSame(403, $this->appel('POST', '/api/avis/generer', $agent, ['periode' => '2026-10'])[0]);
        [$code, $gen] = $this->appel('POST', '/api/avis/generer', $admin, ['periode' => '2026-10']);
        self::assertSame(200, $code, json_encode($gen));
        $ligne = array_values(array_filter($gen['lignes'], static fn ($l) => $l['lieuId'] === $lieu['id']))[0];
        self::assertSame('cree', $ligne['action']);
        self::assertSame(52500, (int) $ligne['montant']);
        $avisId = $ligne['avisId'];

        // Cloche du backoffice : l'administrateur est prévenu des avis à émettre, pas l'agent.
        [$code, $notifs] = $this->appel('GET', '/api/notifications', $admin);
        self::assertSame(200, $code, json_encode($notifs));
        $ids = array_column($notifs['notifications'], 'id');
        self::assertNotEmpty(array_filter($ids, static fn ($id) => str_starts_with($id, 'avis-a-emettre-')));
        [, $notifs] = $this->appel('GET', '/api/notifications', $agent);
        self::assertEmpty(array_filter(array_column($notifs['notifications'], 'id'), static fn ($id) => str_starts_with($id, 'avis-a-emettre-')));

        [$code, $avis] = $this->appel('POST', "/api/avis/$avisId/emettre", $admin);
        self::assertSame(200, $code, json_encode($avis));
        self::assertMatchesRegularExpression('/^LR-\d{4}-00001$/', $avis['numero']);
        self::assertSame('emis', $avis['statut']);
        self::assertSame(422, $this->appel('POST', "/api/avis/$avisId/emettre", $admin)[0], 'déjà émis');

        // ── Paiements (agent) : partiel, dépassement refusé, solde
        [$code, $avis] = $this->appel('POST', "/api/avis/$avisId/paiements", $agent, ['montant' => 20000, 'moyen' => 'mobile_money', 'reference' => 'MM123']);
        self::assertSame(201, $code, json_encode($avis));
        self::assertSame('paye_partiellement', $avis['statut']);
        self::assertSame(32500, (int) $avis['resteAPayer']);
        [$code, $err] = $this->appel('POST', "/api/avis/$avisId/paiements", $agent, ['montant' => 40000, 'moyen' => 'especes']);
        self::assertSame(422, $code);
        self::assertStringContainsString('reste à payer', $err['detail']);
        [, $avis] = $this->appel('POST', "/api/avis/$avisId/paiements", $agent, ['montant' => 32500, 'moyen' => 'especes']);
        self::assertSame('paye', $avis['statut']);
        self::assertSame(0, (int) $avis['resteAPayer']);

        // PDF de l'avis
        $this->client->request('GET', "/api/avis/$avisId/pdf", server: ['HTTP_AUTHORIZATION' => 'Bearer '.$agent]);
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());

        // Le lieu facturé ne peut plus être supprimé ; l'application Android voit la situation du lieu.
        self::assertSame(409, $this->appel('DELETE', '/api/lieux/'.$lieu['id'], $admin)[0]);
        [$code, $situation] = $this->appel('GET', '/api/lieux/'.$lieu['id'].'/redevance', $agent);
        self::assertSame(200, $code);
        self::assertSame('paye', $situation['dernierAvis']['statut']);

        // ── Clés de répartition : 100 % exigés
        [, $auteur] = $this->appel('POST', '/api/ayants_droit', $admin, ['nom' => 'Auteur A', 'nature' => 'personne']);
        [, $editeur] = $this->appel('POST', '/api/ayants_droit', $admin, ['nom' => 'Éditions B', 'nature' => 'societe']);
        [$code, $err] = $this->appel('PUT', "/api/oeuvres/$o1/cles", $admin, ['cles' => [['ayantDroit' => $auteur['id'], 'role' => 'auteur', 'part' => 60]]]);
        self::assertSame(422, $code);
        self::assertStringContainsString('100 %', $err['detail']);
        [$code, $cles] = $this->appel('PUT', "/api/oeuvres/$o1/cles", $admin, ['cles' => [
            ['ayantDroit' => $auteur['id'], 'role' => 'auteur', 'part' => 66.67],
            ['ayantDroit' => $editeur['id'], 'role' => 'editeur', 'part' => 33.33],
        ]]);
        self::assertSame(200, $code, json_encode($cles));
        self::assertTrue($cles['complet']);
        self::assertSame(403, $this->appel('PUT', "/api/oeuvres/$o1/cles", $agent, ['cles' => []])[0]);

        // ── Répartition : 52 500 encaissés − 15 % = 44 625 net ; œuvre 1 (2 diffusions) : 29 750 aux ayants droit,
        //    œuvre 2 (1 diffusion, sans clés) : 14 875 au compte d'attente.
        $aujourdhui = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Libreville')))->format('Y-m-d');
        [$code, $rep] = $this->appel('POST', '/api/repartitions', $admin, ['du' => '2020-01-01', 'au' => $aujourdhui]);
        self::assertSame(201, $code, json_encode($rep));
        self::assertSame(52500, (int) $rep['montantCollecte']);
        self::assertSame(7875, (int) $rep['fraisGestion']);
        self::assertSame(44625, (int) $rep['montantNet']);
        self::assertSame(14875, (int) $rep['montantAttente']);
        [, $benef] = $this->appel('GET', '/api/repartitions/'.$rep['id'].'/beneficiaires', $agent);
        $parNom = array_column($benef['beneficiaires'], 'montant', 'nom');
        self::assertSame(['Auteur A' => 19834.0, 'Éditions B' => 9916.0], array_map('floatval', $parNom), '29 750 × 66,67 % = 19 834,325 ; × 33,33 % = 9 915,675 : le franc restant va au plus fort reste');
        self::assertEqualsWithDelta(44625, array_sum($parNom) + $benef['attente'], 0.001);

        // Validation, puis reprise de l'attente quand les clés de l'œuvre 2 sont complétées.
        self::assertSame(200, $this->appel('POST', '/api/repartitions/'.$rep['id'].'/valider', $admin)[0]);
        self::assertSame(422, $this->appel('POST', '/api/repartitions/'.$rep['id'].'/recalculer', $admin)[0], 'validée : figée');
        $this->appel('PUT', "/api/oeuvres/$o2/cles", $admin, ['cles' => [['ayantDroit' => $editeur['id'], 'role' => 'editeur', 'part' => 100]]]);
        [, $rep2] = $this->appel('POST', '/api/repartitions', $admin, ['du' => '2020-01-01', 'au' => $aujourdhui]);
        self::assertSame(0, $rep2['nbPaiements'], 'paiements déjà répartis');
        self::assertSame(14875, (int) $rep2['repriseAttente']);

        // Un paiement réparti ne s'annule plus.
        $paiementId = $avis['paiements'][0]['id'];
        self::assertSame(422, $this->appel('POST', "/api/paiements/$paiementId/annuler", $admin, ['motif' => 'erreur'])[0]);

        // ── Synthèse et journal d'audit
        [$code, $s] = $this->appel('GET', '/api/redevances/synthese', $agent);
        self::assertSame(200, $code);
        self::assertSame(52500, (int) $s['kpis']['encaisse']);
        self::assertSame(403, $this->appel('GET', '/api/journal', $agent)[0]);
        [$code, $journal] = $this->appel('GET', '/api/journal?entite=Bareme', $admin);
        self::assertSame(200, $code);
        self::assertSame('admin@labrec.local', $journal[0]['utilisateur']);
    }

    /** @return array{0:int,1:int} les deux œuvres diffusées (2 diffusions pour la première, 1 pour la seconde) */
    private function diffusions(int $lieuId, int $n, string $debutUtc): array
    {
        $conn = static::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $ids = $conn->fetchFirstColumn("SELECT id FROM oeuvre ORDER BY id LIMIT 2");
        if (\count($ids) < 2) {
            $conn->executeStatement("INSERT INTO oeuvre (titre, artiste, statut_indexation, nb_empreintes, created_at) VALUES ('Titre 1', 'Artiste', 'sans_audio', 0, now()), ('Titre 2', 'Artiste', 'sans_audio', 0, now())");
            $ids = $conn->fetchFirstColumn("SELECT id FROM oeuvre ORDER BY id LIMIT 2");
        }
        for ($i = 0; $i < $n; ++$i) {
            $debut = (new \DateTimeImmutable($debutUtc))->modify("+$i hours");
            $conn->insert('diffusion', [
                'oeuvre_id' => $i === 2 ? $ids[1] : $ids[0], 'lieu_id' => $lieuId, 'debut' => $debut->format('Y-m-d H:i:s'),
                'fin' => $debut->modify('+200 seconds')->format('Y-m-d H:i:s'), 'duree_secondes' => 200, 'score_confiance' => 0.9,
                'score_max' => 40, 'nb_detections' => 5, 'created_at' => $debut->format('Y-m-d H:i:s'),
            ]);
        }
        // Une diffusion non confirmée (1 détection) n'est pas comptée.
        $conn->insert('diffusion', ['oeuvre_id' => $ids[0], 'lieu_id' => $lieuId, 'debut' => '2026-10-20 21:00:00', 'fin' => '2026-10-20 21:03:00',
            'duree_secondes' => 180, 'score_confiance' => 0.6, 'score_max' => 16, 'nb_detections' => 1, 'created_at' => '2026-10-20 21:00:00']);

        return [(int) $ids[0], (int) $ids[1]];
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
