<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Couverture\Horaires;
use App\Couverture\SuiviCouverture;
use App\Surveillance\SignalAppareil;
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
 * Un jeton par téléphone (code d'enrôlement, renouvellement, révocation, droits limités) et indicateur
 * « heures couvertes / heures d'ouverture ». Sur la base PostgreSQL de test.
 */
#[Group('api')]
final class EnrolementCouvertureApiTest extends WebTestCase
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

    public function testEnrolementJetonPropreEtRevocation(): void
    {
        $admin = $this->jeton('admin@labrec.local', 'admin1234');
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        [, $lieu] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Maquis enrôlé', 'type' => 'maquis']);

        // Seul l'administrateur crée des codes.
        self::assertSame(403, $this->appel('POST', '/api/enrolements', $agent, [])[0]);
        [$code, $e] = $this->appel('POST', '/api/enrolements', $admin, ['nom' => 'Téléphone 7', 'lieu' => $lieu['id'], 'dureeHeures' => 48]);
        self::assertSame(201, $code, json_encode($e));
        self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $e['code']);
        self::assertSame('actif', $e['statut']);
        self::assertSame(422, $this->appel('POST', '/api/enrolements', $admin, ['dureeHeures' => 0])[0]);

        // Le téléphone échange le code (saisi en minuscules, sans tiret) contre son propre jeton, sans compte.
        $saisie = strtolower(str_replace('-', ' ', $e['code']));
        [$code, $r] = $this->appel('POST', '/api/appareils/enroler', null, ['code' => $saisie, 'appareilId' => 'tel-enrole', 'modele' => 'Tecno Pop 7', 'versionAppli' => '1.1.0']);
        self::assertSame(200, $code, json_encode($r));
        self::assertSame('Téléphone 7', $r['appareil']['nom']);
        self::assertSame($lieu['id'], $r['appareil']['lieu']['id']);
        $jeton = $r['token'];
        self::assertEqualsWithDelta(time() + 30 * 86400, self::payload($jeton)['exp'], 60);
        self::assertContains('enrole', $this->typesPublies(), 'enrôlement publié en temps réel');

        // Usage unique ; un code inconnu donne la même réponse.
        self::assertSame(422, $this->appel('POST', '/api/appareils/enroler', null, ['code' => $e['code'], 'appareilId' => 'autre'])[0]);
        self::assertSame(422, $this->appel('POST', '/api/appareils/enroler', null, ['code' => 'ZZZZ-ZZZZ', 'appareilId' => 'autre'])[0]);
        $liste = $this->appel('GET', '/api/enrolements', $admin)[1]['enrolements'];
        self::assertSame('utilise', $liste[0]['statut']);
        self::assertSame('Téléphone 7', $liste[0]['appareil']['nom']);

        // Droits du téléphone : ses envois, les lieux, la redevance du lieu, l'index… et rien d'autre.
        $signal = ['appareilId' => 'tel-enrole', 'ecouteActive' => true, 'lieuId' => $lieu['id']];
        self::assertSame(200, $this->appel('POST', '/api/appareils/signal', $jeton, $signal)[0]);
        self::assertSame(403, $this->appel('POST', '/api/appareils/signal', $jeton, ['appareilId' => 'un-autre'] + $signal)[0], 'jeton d\'un autre appareil');
        self::assertSame(200, $this->appel('GET', '/api/lieux', $jeton)[0]);
        self::assertSame(200, $this->appel('GET', '/api/lieux/'.$lieu['id'].'/redevance', $jeton)[0]);
        self::assertSame(200, $this->appel('GET', '/api/catalogue/index-local', $jeton)[0]);
        self::assertSame(403, $this->appel('POST', '/api/lieux', $jeton, ['nom' => 'Interdit', 'type' => 'bar'])[0]);
        self::assertSame(403, $this->appel('GET', '/api/notifications', $jeton)[0]);
        self::assertSame(403, $this->appel('GET', '/api/appareils', $jeton)[0]);
        self::assertSame(403, $this->appel('POST', '/api/temps-reel/abonnement', $jeton)[0]);
        // Le téléphone est fixé à son lieu : il ne voit que lui, ne peut pas envoyer pour un autre ni s'y déplacer.
        [, $autre] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Bar voisin', 'type' => 'bar']);
        $visibles = $this->appel('GET', '/api/lieux', $jeton)[1];
        self::assertSame([$lieu['id']], array_column($visibles, 'id'));
        self::assertSame(404, $this->appel('GET', '/api/lieux/'.$autre['id'], $jeton)[0]);
        self::assertSame(403, $this->appel('GET', '/api/lieux/'.$autre['id'].'/redevance', $jeton)[0]);
        $fenetre = ['appareilId' => 'tel-enrole', 'capturedAt' => '2026-12-10T20:00:00Z', 'dureeSecondes' => 12, 'algoVersion' => 1, 'hashes' => [12, 34], 'offsets' => [0, 1]];
        [$code, $m] = $this->appel('POST', '/api/match', $jeton, ['lieuId' => $autre['id']] + $fenetre);
        self::assertSame(403, $code, json_encode($m));
        self::assertStringContainsString('Maquis enrôlé', $m['detail'] ?? '');
        self::assertSame(200, $this->appel('POST', '/api/match', $jeton, ['lieuId' => $lieu['id']] + $fenetre)[0]);
        // Un signal portant un autre lieu ne le déplace pas ; la réponse rappelle le lieu affecté.
        [, $sig] = $this->appel('POST', '/api/appareils/signal', $jeton, ['lieuId' => $autre['id']] + $signal);
        self::assertSame($lieu['id'], $sig['lieu']['id']);
        // Seul l'administrateur le déplace ; le téléphone l'apprend par son signal suivant.
        $idTel = $r['appareil']['id'];
        self::assertSame(200, $this->appel('PATCH', "/api/appareils/$idTel", $admin, ['lieu' => '/api/lieux/'.$autre['id']])[0]);
        self::assertSame($autre['id'], $this->appel('POST', '/api/appareils/signal', $jeton, $signal)[1]['lieu']['id']);
        self::assertSame(200, $this->appel('GET', '/api/lieux/'.$autre['id'], $jeton)[0]);
        self::assertSame(200, $this->appel('PATCH', "/api/appareils/$idTel", $admin, ['lieu' => '/api/lieux/'.$lieu['id']])[0]);
        // Un agent, lui, choisit librement le lieu.
        self::assertSame(200, $this->appel('POST', '/api/match', $agent, ['lieuId' => $autre['id'], 'appareilId' => 'tel-agent'] + $fenetre)[0]);

        // Un agent garde ses accès au téléphone (connexion par compte).
        self::assertSame(200, $this->appel('POST', '/api/appareils/signal', $agent, ['appareilId' => 'tel-agent', 'ecouteActive' => true])[0]);

        // Renouvellement par le téléphone ; refusé à un agent.
        [$code, $n] = $this->appel('POST', '/api/appareils/jeton', $jeton);
        self::assertSame(200, $code);
        self::assertSame(200, $this->appel('POST', '/api/appareils/signal', $n['token'], $signal)[0]);
        self::assertSame(403, $this->appel('POST', '/api/appareils/jeton', $agent)[0]);

        // Révocation : les deux jetons sont refusés aussitôt, même un agent ne peut plus envoyer pour ce téléphone.
        $id = $r['appareil']['id'];
        self::assertSame(403, $this->appel('POST', "/api/appareils/$id/revoquer", $agent)[0]);
        [$code, $rv] = $this->appel('POST', "/api/appareils/$id/revoquer", $admin);
        self::assertSame(200, $code);
        self::assertFalse($rv['actif']);
        self::assertSame(401, $this->appel('POST', '/api/appareils/signal', $jeton, $signal)[0]);
        self::assertSame(401, $this->appel('POST', '/api/appareils/signal', $n['token'], $signal)[0]);
        self::assertSame(403, $this->appel('POST', '/api/appareils/signal', $agent, $signal)[0]);
        $appareil = $this->appel('GET', "/api/appareils/$id", $admin)[1];
        self::assertFalse($appareil['enrole']);
        self::assertNotNull($appareil['revoqueLe']);

        // Nouvel enrôlement : nouveau jeton valide, l'ancien reste refusé.
        $e2 = $this->appel('POST', '/api/enrolements', $admin, [])[1];
        $r2 = $this->appel('POST', '/api/appareils/enroler', null, ['code' => $e2['code'], 'appareilId' => 'tel-enrole'])[1];
        self::assertSame(200, $this->appel('POST', '/api/appareils/signal', $r2['token'], $signal)[0]);
        self::assertSame(401, $this->appel('POST', '/api/appareils/signal', $n['token'], $signal)[0]);
        self::assertTrue($this->appel('GET', "/api/appareils/$id", $admin)[1]['enrole']);
    }

    public function testHorairesDuLieu(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        [, $lieu] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Bar horaires', 'type' => 'bar', 'horaires' => ['5' => [['18:00', '02:00']], '1' => []]]);
        self::assertSame(['1' => [], '5' => [['18:00', '02:00']]], $lieu['horaires']);

        [$code, $r] = $this->appel('PATCH', '/api/lieux/'.$lieu['id'], $agent, ['horaires' => ['8' => []]]);
        self::assertSame(422, $code, json_encode($r));
        self::assertSame(422, $this->appel('PATCH', '/api/lieux/'.$lieu['id'], $agent, ['horaires' => ['1' => [['25:00', '02:00']]]])[0]);
        self::assertSame(422, $this->appel('PATCH', '/api/lieux/'.$lieu['id'], $agent, ['horaires' => ['1' => [['18:00', '18:00']]]])[0]);
        self::assertNull($this->appel('PATCH', '/api/lieux/'.$lieu['id'], $agent, ['horaires' => null])[1]['horaires']);

        // Une plage de nuit déborde sur le lendemain, et celle de la veille sur le premier jour.
        $tz = new \DateTimeZone('Africa/Libreville');
        $plages = Horaires::plages(['7' => [['18:00', '02:00']], '1' => [['18:00', '00:00']]], new \DateTimeImmutable('2026-12-07 00:00', $tz), new \DateTimeImmutable('2026-12-08 00:00', $tz), $tz);
        self::assertSame([120 * 60, 360 * 60], array_map(static fn (array $p) => $p[1] - $p[0], $plages));
    }

    public function testCouvertureHeuresOuverture(): void
    {
        $agent = $this->jeton('agent@labrec.local', 'agent1234');
        // Ouvert le dimanche et le lundi de 18 h à 2 h (heure de Libreville, UTC+1).
        [, $lieu] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Night-club couvert', 'type' => 'boite_de_nuit', 'horaires' => ['7' => [['18:00', '02:00']], '1' => [['18:00', '02:00']]]]);
        [, $autre] = $this->appel('POST', '/api/lieux', $agent, ['nom' => 'Bar sans horaires', 'type' => 'bar']);
        $c = static::getContainer();
        $suivi = $c->get(SuiviCouverture::class);

        // Lundi 7/12 : 20:00-20:59 locales (dans les horaires), 10:00-10:29 (hors horaires) ; deux téléphones ensemble ne comptent pas double.
        $suivi->marquer($lieu['id'], new \DateTimeImmutable('2026-12-07 19:00:00 UTC'), new \DateTimeImmutable('2026-12-07 19:59:30 UTC'));
        $suivi->marquer($lieu['id'], new \DateTimeImmutable('2026-12-07 19:10:00 UTC'), new \DateTimeImmutable('2026-12-07 19:20:00 UTC'));
        $suivi->marquer($lieu['id'], new \DateTimeImmutable('2026-12-07 09:00:00 UTC'), new \DateTimeImmutable('2026-12-07 09:29:00 UTC'));
        $suivi->marquer($autre['id'], new \DateTimeImmutable('2026-12-07 12:00:00 UTC'), new \DateTimeImmutable('2026-12-07 12:09:00 UTC'));

        // Signaux de vie : continus à moins de 150 s d'écart (minutes 30 et 31), isolé sinon (minute 40).
        $surveillance = $c->get(SurveillanceAppareils::class);
        foreach (['21:30:10', '21:31:05', '21:40:00'] as $h) {
            $surveillance->signal(SignalAppareil::depuis(['appareilId' => 'tel-couverture', 'ecouteActive' => true, 'lieuId' => $lieu['id']]), new \DateTimeImmutable("2026-12-07 $h UTC"));
        }

        [$code, $r] = $this->appel('GET', '/api/stats/couverture?du=2026-12-07&au=2026-12-07', $agent);
        self::assertSame(200, $code, json_encode($r));
        $l = current(array_filter($r['lieux'], static fn ($x) => $x['lieu']['id'] === $lieu['id']));
        self::assertTrue($l['horairesDefinis']);
        self::assertSame(480, $l['minutesOuverture'], '0 h-2 h (nuit de dimanche) + 18 h-24 h');
        self::assertSame(63, $l['minutesCouvertesOuverture']);
        self::assertSame(93, $l['minutesCouvertes']);
        self::assertSame(30, $l['minutesHorsHoraires']);
        self::assertEqualsWithDelta(63 / 480, $l['taux'], 0.0001);
        $a = current(array_filter($r['lieux'], static fn ($x) => $x['lieu']['id'] === $autre['id']));
        self::assertFalse($a['horairesDefinis']);
        self::assertNull($a['taux']);
        self::assertSame(10, $a['minutesCouvertes']);
        self::assertArrayNotHasKey('jours', $l);

        // Détail d'un lieu, jour par jour, sur deux jours.
        $d = $this->appel('GET', '/api/stats/couverture?du=2026-12-07&au=2026-12-08&lieu='.$lieu['id'], $agent)[1];
        self::assertCount(1, $d['lieux']);
        self::assertSame(['2026-12-07', '2026-12-08'], array_column($d['lieux'][0]['jours'], 'jour'));
        self::assertSame([480, 120], array_column($d['lieux'][0]['jours'], 'minutesOuverture'));
        self::assertSame(400, $this->appel('GET', '/api/stats/couverture?du=2026-01-01&au=2026-12-31', $agent)[0], '92 jours au plus');
    }

    /** @return list<string> */
    private function typesPublies(): array
    {
        return array_map(static fn (array $p) => $p['donnees']['type'], static::getContainer()->get(DiffuseurMemoire::class)->publications);
    }

    /** @return array<string, mixed> */
    private static function payload(string $jwt): array
    {
        return json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);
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
