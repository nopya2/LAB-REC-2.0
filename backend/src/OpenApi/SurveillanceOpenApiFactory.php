<?php

declare(strict_types=1);

namespace App\OpenApi;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\MediaType;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response;
use ApiPlatform\OpenApi\OpenApi;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;

/**
 * Documente dans /api/docs les routes de surveillance des téléphones et de comptage hors ligne
 * (contrôleurs Symfony, hors API Platform). Voir docs/hors-ligne-et-surveillance.md.
 */
#[AsDecorator('api_platform.openapi.factory')]
final class SurveillanceOpenApiFactory implements OpenApiFactoryInterface
{
    private const TAG = 'Téléphones';

    public function __construct(private readonly OpenApiFactoryInterface $decore)
    {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decore)($context);
        $paths = $openApi->getPaths();

        $json = static fn (string $description, array $exemple): Response => new Response(
            $description,
            new \ArrayObject(['application/json' => new MediaType(schema: new \ArrayObject(['type' => 'object']), example: $exemple)]),
        );
        $erreurs = ['401' => new Response('Jeton absent, expiré ou révoqué'), '403' => new Response('Appareil désactivé ou rôle insuffisant')];

        $paths->addPath('/api/appareils/signal', ($paths->getPath('/api/appareils/signal') ?? new PathItem())->withPost(new Operation(
            operationId: 'post_appareils_signal',
            tags: [self::TAG],
            responses: ['200' => $json('État de l\'appareil après le signal', ['appareil' => ['id' => 4, 'nom' => 'Téléphone 3', 'etat' => 'actif'], 'delaiInactiviteMinutes' => 10]),
                '422' => new Response('appareilId manquant ou trop long')] + $erreurs,
            summary: 'Signal de vie d\'un téléphone',
            description: "Envoyé chaque minute pendant l'écoute, puis une dernière fois avec ecouteActive = false quand l'agent arrête.\n"
                ."Sans signal pendant surveillance.delai_inactivite_min minutes, l'appareil passe « inactif » et le backoffice est alerté en temps réel (Mercure).\n"
                ."« alerte » : problème détecté par le téléphone (silence prolongé, micro muet, surchauffe, batterie faible) ; null le lève.\n\n"
                .'Accès : jeton propre du téléphone (enrôlement, ROLE_APPAREIL, limité à son propre appareilId ; un lieuId différent de son lieu affecté est ignoré, et la réponse donne ce lieu dans « lieu ») ou agent. Un agent qui se connecte avec l\'en-tête X-LabRec-Client: android obtient lui aussi un jeton de 30 jours (JWT_TTL_APPAREIL).',
            requestBody: new RequestBody(
                content: new \ArrayObject(['application/json' => new MediaType(schema: new \ArrayObject(['type' => 'object']), example: [
                    'appareilId' => '1f0c…', 'ecouteActive' => true, 'lieuId' => 3, 'batteriePct' => 82, 'enCharge' => true, 'temperatureC' => 34.5,
                    'reseau' => 'wifi', 'fileAttente' => 0, 'niveauDb' => -28.4, 'niveauMoyenDb' => -31.0, 'alerte' => null,
                    'latitude' => 0.3901, 'longitude' => 9.4544, 'modele' => 'Xiaomi 24116RACCG', 'versionAppli' => '1.0.0',
                ])]),
                required: true,
            ),
        )));

        $paths->addPath('/api/temps-reel/abonnement', ($paths->getPath('/api/temps-reel/abonnement') ?? new PathItem())->withPost(new Operation(
            operationId: 'post_temps_reel_abonnement',
            tags: [self::TAG],
            responses: ['200' => $json('Abonnement ouvert (cookie mercureAuthorization posé pour /.well-known/mercure)', [
                'actif' => true, 'hub' => '/.well-known/mercure', 'sujets' => ['https://labrec.local/appareils'], 'expire' => '2026-12-13T22:00:00+00:00',
            ])] + $erreurs,
            summary: 'S\'abonner aux alertes temps réel',
            description: "Le navigateur ouvre ensuite un EventSource sur hub?topic=<sujet>. Chaque message : {id, type, niveau, message, date, appareil{id, nom, etat, lieu}}, "
                ."type parmi demarre, arrete, inactif, retabli, alerte, alerte_levee.\n\nRôle requis : agent (ou administrateur).",
        )));

        $paths->addPath('/api/catalogue/index-local', ($paths->getPath('/api/catalogue/index-local') ?? new PathItem())->withGet(new Operation(
            operationId: 'get_catalogue_index_local',
            tags: [self::TAG],
            responses: [
                '200' => new Response('Index binaire (gzip), en-têtes ETag et X-LabRec-Index-Version', new \ArrayObject(['application/octet-stream' => new MediaType(schema: new \ArrayObject(['type' => 'string', 'format' => 'binary']))])),
                '304' => new Response('Inchangé depuis la version envoyée dans If-None-Match'),
            ] + $erreurs,
            summary: 'Index allégé du catalogue (comptage hors ligne)',
            description: "Une empreinte sur deux, choisie par une règle partagée avec le téléphone, avec les seuils adaptés. Format décrit dans docs/hors-ligne-et-surveillance.md.\n\nAccès : téléphone enrôlé ou agent.",
            parameters: [new Parameter('If-None-Match', 'header', 'Version déjà présente sur le téléphone', false, schema: ['type' => 'string'])],
        )));

        $this->enrolement($paths, $json, $erreurs);
        $this->couverture($paths, $json, $erreurs);
        $this->fiches($paths, $json, $erreurs);

        return $openApi;
    }

    /** Enrôlement des téléphones : codes à usage unique, jeton propre, renouvellement, révocation (docs/deploiement-terrain.md). */
    private function enrolement(\ApiPlatform\OpenApi\Model\Paths $paths, \Closure $json, array $erreurs): void
    {
        $corps = static fn (array $exemple): RequestBody => new RequestBody(
            content: new \ArrayObject(['application/json' => new MediaType(schema: new \ArrayObject(['type' => 'object']), example: $exemple)]),
            required: true,
        );
        $code = ['id' => 7, 'code' => 'K7QM-3XPA', 'nom' => 'Téléphone 12 — Akanda', 'lieu' => ['id' => 3, 'nom' => 'Bar Le Komo'],
            'expireLe' => '2026-12-14T10:00:00+00:00', 'utiliseLe' => null, 'appareil' => null, 'statut' => 'actif',
            'creePar' => 'Administrateur', 'createdAt' => '2026-12-13T10:00:00+00:00'];

        $paths->addPath('/api/enrolements', ($paths->getPath('/api/enrolements') ?? new PathItem())
            ->withGet(new Operation(
                operationId: 'get_enrolements',
                tags: [self::TAG],
                responses: ['200' => $json('Codes encore valables, et codes utilisés ces 7 derniers jours', ['enrolements' => [$code]])] + $erreurs,
                summary: 'Codes d\'enrôlement',
                description: 'Rôle requis : administrateur.',
            ))
            ->withPost(new Operation(
                operationId: 'post_enrolements',
                tags: [self::TAG],
                responses: ['201' => $json('Code créé', $code), '422' => new Response('Durée hors 1..720 h ou lieu inconnu')] + $erreurs,
                summary: 'Créer un code d\'enrôlement',
                description: "Code XXXX-XXXX à usage unique, valable dureeHeures (1 à 720). Le nom et le lieu sont appliqués au téléphone qui l'utilise.\n"
                    ."À saisir sur le téléphone ou à pousser par le MDM (clé codeEnrolement).\n\nRôle requis : administrateur.",
                requestBody: $corps(['nom' => 'Téléphone 12 — Akanda', 'lieu' => 3, 'dureeHeures' => 24]),
            )));

        $paths->addPath('/api/enrolements/{id}', ($paths->getPath('/api/enrolements/{id}') ?? new PathItem())->withDelete(new Operation(
            operationId: 'delete_enrolement',
            tags: [self::TAG],
            responses: ['204' => new Response('Code annulé'), '404' => new Response('Code inconnu')] + $erreurs,
            summary: 'Annuler un code d\'enrôlement',
            description: 'Rôle requis : administrateur.',
            parameters: [new Parameter('id', 'path', 'Identifiant du code', true, schema: ['type' => 'integer'])],
        )));

        $paths->addPath('/api/appareils/enroler', ($paths->getPath('/api/appareils/enroler') ?? new PathItem())->withPost(new Operation(
            operationId: 'post_appareils_enroler',
            tags: [self::TAG],
            responses: [
                '200' => $json('Jeton propre du téléphone (30 jours)', ['token' => 'eyJ…', 'expire' => '2027-01-12T10:05:00+00:00',
                    'appareil' => ['id' => 9, 'nom' => 'Téléphone 12 — Akanda', 'lieu' => ['id' => 3, 'nom' => 'Bar Le Komo']]]),
                '422' => new Response('Code d\'enrôlement invalide, déjà utilisé ou expiré'),
            ],
            summary: 'Enrôler un téléphone avec un code',
            description: "Route publique : le code fait office d'authentification. Casse, espaces et tirets sont ignorés.\n"
                ."Le jeton porte l'identité appareil:<appareilId> (ROLE_APPAREIL) et une version (claim jv) : révoquer ou ré-enrôler le téléphone invalide tous ses jetons précédents.\n"
                .'Le jeton ne donne accès qu\'aux routes du téléphone : signal, match, index local, lecture des lieux, redevance du lieu, renouvellement.',
            requestBody: $corps(['code' => 'K7QM-3XPA', 'appareilId' => '1f0c…', 'modele' => 'Xiaomi 24116RACCG', 'versionAppli' => '1.0.0']),
            security: [],
        )));

        $paths->addPath('/api/appareils/jeton', ($paths->getPath('/api/appareils/jeton') ?? new PathItem())->withPost(new Operation(
            operationId: 'post_appareils_jeton',
            tags: [self::TAG],
            responses: ['200' => $json('Nouveau jeton (30 jours), même version', ['token' => 'eyJ…', 'expire' => '2027-01-28T10:05:00+00:00'])] + $erreurs,
            summary: 'Renouveler le jeton du téléphone',
            description: "Appelé par l'appli quand son jeton expire dans moins de 15 jours. Refusé (403) pour un jeton d'agent ; 401 si le téléphone a été révoqué.\n\nAccès : téléphone enrôlé.",
        )));

        $paths->addPath('/api/appareils/{id}/revoquer', ($paths->getPath('/api/appareils/{id}/revoquer') ?? new PathItem())->withPost(new Operation(
            operationId: 'post_appareils_revoquer',
            tags: [self::TAG],
            responses: ['200' => $json('Appareil révoqué et désactivé', ['id' => 9, 'actif' => false, 'revoqueLe' => '2026-12-20T08:00:00+00:00']),
                '404' => new Response('Appareil inconnu')] + $erreurs,
            summary: 'Révoquer un téléphone',
            description: "Tous les jetons du téléphone deviennent invalides immédiatement (401) ; un événement « revoque » est publié en temps réel.\n"
                ."Pour le remettre en service : nouveau code d'enrôlement.\n\nRôle requis : administrateur.",
            parameters: [new Parameter('id', 'path', 'Identifiant de l\'appareil', true, schema: ['type' => 'integer'])],
        )));
    }

    /** Couverture d'écoute : minutes écoutées pendant les heures d'ouverture des lieux. */
    private function couverture(\ApiPlatform\OpenApi\Model\Paths $paths, \Closure $json, array $erreurs): void
    {
        $paths->addPath('/api/stats/couverture', ($paths->getPath('/api/stats/couverture') ?? new PathItem())->withGet(new Operation(
            operationId: 'get_stats_couverture',
            tags: ['Statistiques'],
            responses: [
                '200' => $json('Couverture par lieu', ['du' => '2026-12-07', 'au' => '2026-12-13', 'lieux' => [[
                    'lieu' => ['id' => 3, 'nom' => 'Bar Le Komo', 'type' => 'bar', 'ville' => 'Libreville'], 'horairesDefinis' => true,
                    'minutesOuverture' => 2940, 'minutesCouvertesOuverture' => 2511, 'minutesCouvertes' => 2604, 'minutesHorsHoraires' => 93, 'taux' => 0.854,
                ]]]),
                '400' => new Response('Période invalide ou supérieure à 92 jours'),
            ] + $erreurs,
            summary: 'Heures couvertes / heures d\'ouverture',
            description: "Une minute est couverte si un téléphone du lieu écoutait (signal de vie ou fenêtre envoyée). Les heures d'ouverture se règlent sur chaque lieu (champ horaires).\n"
                ."taux = minutesCouvertesOuverture / minutesOuverture, null si le lieu n'a pas d'horaires. Avec lieu=…, le détail par jour (jours[]) est ajouté.\n"
                ."Dates du..au incluses, en heure de Libreville ; par défaut les 7 derniers jours.\n\nRôle requis : agent (ou administrateur).",
            parameters: [
                new Parameter('du', 'query', 'Premier jour (AAAA-MM-JJ)', false, schema: ['type' => 'string', 'format' => 'date']),
                new Parameter('au', 'query', 'Dernier jour inclus (AAAA-MM-JJ)', false, schema: ['type' => 'string', 'format' => 'date']),
                new Parameter('lieu', 'query', 'Limiter à un lieu (ajoute le détail par jour)', false, schema: ['type' => 'integer']),
            ],
        )));
    }
    /** Heures de pointe, répertoire diffusé et revenus d'une œuvre (fiches lieu / œuvre, tableau de bord). */
    private function fiches(\ApiPlatform\OpenApi\Model\Paths $paths, \Closure $json, array $erreurs): void
    {
        $filtres = [
            new Parameter('du', 'query', 'Premier jour (AAAA-MM-JJ, heure de Libreville)', false, schema: ['type' => 'string', 'format' => 'date']),
            new Parameter('au', 'query', 'Dernier jour inclus (AAAA-MM-JJ)', false, schema: ['type' => 'string', 'format' => 'date']),
            new Parameter('lieu', 'query', 'Limiter à un lieu', false, schema: ['type' => 'integer']),
            new Parameter('oeuvre', 'query', 'Limiter à une œuvre', false, schema: ['type' => 'integer']),
        ];
        $paths->addPath('/api/stats/heures', ($paths->getPath('/api/stats/heures') ?? new PathItem())->withGet(new Operation(
            operationId: 'get_stats_heures',
            tags: ['Statistiques'],
            responses: ['200' => $json('Diffusions par jour de la semaine et heure', [['jour' => 5, 'heure' => 22, 'diffusions' => 41]])] + $erreurs,
            summary: 'Heures de pointe',
            description: "Diffusions comptées par jour de la semaine (1 = lundi … 7 = dimanche) et heure locale (0–23). Les cases sans diffusion sont absentes.\n\nRôle requis : agent (ou administrateur).",
            parameters: $filtres,
        )));
        $paths->addPath('/api/stats/repertoire', ($paths->getPath('/api/stats/repertoire') ?? new PathItem())->withGet(new Operation(
            operationId: 'get_stats_repertoire',
            tags: ['Statistiques'],
            responses: ['200' => $json('Répertoire diffusé', [
                'origines' => [['origine' => 'national', 'diffusions' => 465], ['origine' => 'etranger', 'diffusions' => 415], ['origine' => null, 'diffusions' => 13]],
                'genres' => [['code' => 'rumba', 'libelle' => 'Rumba / Soukous', 'diffusions' => 114]],
                'langues' => [['code' => 'fang', 'libelle' => 'Fang', 'diffusions' => 114]],
            ])] + $erreurs,
            summary: 'Répertoire diffusé (national / étranger, genres, langues)',
            description: "Diffusions comptées selon l'origine, le genre et la langue de l'œuvre (référentiels). Code null = œuvres non classées.\n\nRôle requis : agent (ou administrateur).",
            parameters: $filtres,
        )));
        $paths->addPath('/api/oeuvres/{id}/revenus', ($paths->getPath('/api/oeuvres/{id}/revenus') ?? new PathItem())->withGet(new Operation(
            operationId: 'get_oeuvre_revenus',
            tags: ['Oeuvre'],
            responses: ['200' => $json('Revenus de l\'œuvre', [
                'devise' => 'XAF', 'total' => 11500, 'attente' => 1500, 'brouillon' => 700,
                'parAyantDroit' => [['ayantDroit' => ['id' => 4, 'nom' => 'Serge Egniga'], 'role' => 'auteur', 'montant' => 10000], ['ayantDroit' => null, 'role' => null, 'montant' => 1500]],
                'parRepartition' => [['id' => 2, 'encaisseDu' => '2026-10-01', 'encaisseAu' => '2026-10-30', 'valideeLe' => '2026-11-05', 'montant' => 5500]],
            ]), '404' => new Response('Œuvre introuvable')] + $erreurs,
            summary: 'Sommes réparties pour une œuvre',
            description: "Lignes des répartitions validées : par ayant droit (ayantDroit null = part restée au compte d'attente, clés incomplètes) et par répartition. brouillon = montant des répartitions pas encore validées.\n\nRôle requis : agent (ou administrateur).",
            parameters: [new Parameter('id', 'path', 'Identifiant de l\'œuvre', true, schema: ['type' => 'integer'])],
        )));
    }
}
