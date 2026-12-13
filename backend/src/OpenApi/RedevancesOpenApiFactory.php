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
 * Documente dans /api/docs les routes « métier » du module redevances (contrôleurs Symfony, hors API Platform).
 * Montants en unités de la devise (XAF) ; dates AAAA-MM-JJ, jours du pays d'exploitation.
 */
#[AsDecorator('api_platform.openapi.factory')]
final class RedevancesOpenApiFactory implements OpenApiFactoryInterface
{
    private const TAG = 'Redevances';

    /** chemin → méthode → [résumé, description, rôle, exemple de corps|null, paramètres de requête, type de réponse] */
    private const ROUTES = [
        '/api/redevances/references' => ['get' => ['Listes de valeurs des barèmes', 'Types d\'établissement, modes de calcul, périodicités, critères de tranches et conditions des coefficients.', 'agent', null, [], 'json']],
        '/api/baremes' => ['post' => ['Créer un barème et sa première version', 'Le code est unique (majuscules). Un type d\'établissement ne relève que d\'un barème actif à une date donnée.', 'admin', [
            'code' => 'DEBITS-BOISSONS', 'nom' => 'Débits de boissons', 'description' => '…',
            'version' => ['validDu' => '2026-01-01', 'typesEtablissement' => ['bar', 'snack_bar'], 'modeCalcul' => 'criteres', 'periodicite' => 'mensuelle', 'devise' => 'XAF',
                'tranches' => [['critere' => 'surface_m2', 'borneMin' => null, 'borneMax' => 30, 'montant' => 10000], ['critere' => 'zone', 'valeur' => 'Louis', 'coefficient' => 1.2]],
                'coefficients' => [['libelle' => 'Musique live', 'sens' => 'majoration', 'tauxPct' => 25, 'condition' => 'musique_live']]],
        ], [], 'json']],
        '/api/baremes/{id}/versions' => ['post' => ['Nouvelle version d\'un barème', "Les versions sont immuables : un changement de tarif crée une version qui commence le 1er jour d'une période (non encore facturée) et clôt la précédente la veille.\nModes : forfait (montantForfait), criteres (tranches), diffusion (montantParDiffusion), mixte (forfaitMinimum + seuilDiffusions + montantParDiffusion).", 'admin', [
            'validDu' => '2026-11-01', 'typesEtablissement' => ['restaurant'], 'modeCalcul' => 'mixte', 'periodicite' => 'mensuelle', 'forfaitMinimum' => 15000, 'seuilDiffusions' => 150, 'montantParDiffusion' => 100,
        ], [], 'json']],
        '/api/redevances/simuler' => ['post' => ['Simuler la redevance d\'un lieu', 'Calcul détaillé ligne par ligne pour la période contenant « date ». « version » force une version de barème ; « caracteristiques » et « nbDiffusions » remplacent ceux du lieu pour tester une hypothèse.', 'agent', [
            'lieu' => 3, 'date' => '2026-12-11', 'version' => null, 'nbDiffusions' => null, 'caracteristiques' => ['surfaceM2' => 60, 'musiqueLive' => true],
        ], [], 'json']],
        '/api/lieux/{id}/redevance' => ['get' => ['Redevance d\'un lieu (application mobile)', 'Estimation pour la période en cours (diffusions comptées à ce jour), dernier avis émis et avis impayés.', 'agent', null, [], 'json']],
        '/api/oeuvres/{id}/cles' => [
            'get' => ['Clés de répartition d\'une œuvre', 'Ayants droit, rôles et parts (en %).', 'agent', null, [], 'json'],
            'put' => ['Remplacer les clés d\'une œuvre', 'Le total doit faire exactement 100 % (liste vide = aucune clé). Rôles : auteur, compositeur, arrangeur, editeur, interprete, producteur.', 'admin', [
                'cles' => [['ayantDroit' => 1, 'role' => 'auteur', 'part' => 50], ['ayantDroit' => 2, 'role' => 'editeur', 'part' => 50]],
            ], [], 'json'],
        ],
        '/api/avis/generer' => ['post' => ['Générer les avis d\'un mois clos', 'Crée (ou recalcule s\'ils ne sont pas émis) les avis des périodes qui se terminent à la fin du mois : mensuelles, trimestrielles en mars/juin/septembre/décembre, annuelles en décembre. Aussi lancé automatiquement le 1er de chaque mois.', 'admin', ['periode' => '2026-11', 'lieu' => null, 'simulation' => false], [], 'json']],
        '/api/avis/emettre' => ['post' => ['Émettre des avis par lot', 'Attribue les numéros LR-AAAA-NNNNN (sans trou) et l\'échéance (réglage facturation.delai_paiement_jours).', 'admin', ['ids' => [12, 13]], [], 'json']],
        '/api/avis/{id}/emettre' => ['post' => ['Émettre un avis', 'Statut à_emettre → emis.', 'admin', null, [], 'json']],
        '/api/avis/{id}/recalculer' => ['post' => ['Recalculer un avis non émis', 'Après modification des caractéristiques du lieu ou des diffusions. Un avis émis n\'est jamais recalculé.', 'admin', null, [], 'json']],
        '/api/avis/{id}/annuler' => ['post' => ['Annuler un avis', 'Motif obligatoire ; le numéro reste attribué. Les paiements doivent avoir été annulés avant.', 'admin', ['motif' => 'Établissement fermé sur la période'], [], 'json']],
        '/api/avis/{id}/paiements' => ['post' => ['Enregistrer un paiement', 'Moyens : especes, mobile_money, virement. Le montant ne peut pas dépasser le reste à payer (pénalités comprises). Statut recalculé : payé partiellement, payé, en retard.', 'agent', ['date' => '2026-12-11', 'montant' => 25000, 'moyen' => 'mobile_money', 'reference' => 'MP261211.1532.A12345', 'commentaire' => null], [], 'json']],
        '/api/avis/{id}/pdf' => ['get' => ['Avis au format PDF', 'Numéro, période, établissement, détail du calcul, paiements, reste à payer et échéance.', 'agent', null, [], 'pdf']],
        '/api/paiements/{id}/annuler' => ['post' => ['Annuler un paiement', 'Motif obligatoire. Impossible une fois le paiement réparti aux ayants droit.', 'admin', ['motif' => 'Chèque rejeté'], [], 'json']],
        '/api/repartitions' => ['post' => ['Créer une répartition (brouillon)', "Répartit les paiements encaissés entre « du » et « au » (inclus) et pas encore répartis : frais de gestion (réglage repartition.frais_gestion_pct), puis partage au prorata des diffusions de chaque œuvre dans le lieu payeur sur la période de l'avis (pot commun de tous les lieux si le lieu n'a aucune diffusion), puis selon les clés (compte d'attente si incomplètes). Partages au franc, méthode du plus fort reste.", 'admin', ['du' => '2026-11-01', 'au' => '2026-11-30'], [], 'json']],
        '/api/repartitions/{id}' => ['delete' => ['Supprimer un brouillon de répartition', '', 'admin', null, [], 'vide']],
        '/api/repartitions/{id}/recalculer' => ['post' => ['Recalculer un brouillon', '', 'admin', null, [], 'json']],
        '/api/repartitions/{id}/valider' => ['post' => ['Valider une répartition', 'Ses paiements sont marqués répartis et ne seront plus redistribués ; l\'attente des œuvres dont les clés sont complétées est reprise dans une répartition ultérieure.', 'admin', null, [], 'json']],
        '/api/repartitions/{id}/lignes' => ['get' => ['Détail d\'une répartition', 'Une ligne par avis, œuvre, ayant droit et rôle (ayant droit vide = compte d\'attente).', 'agent', null, [], 'json']],
        '/api/repartitions/{id}/beneficiaires' => ['get' => ['Montants par ayant droit (une répartition)', '', 'agent', null, [], 'json']],
        '/api/redevances/beneficiaires' => ['get' => ['Montants à reverser par ayant droit', 'Toutes répartitions validées ; filtre facultatif sur les dates d\'encaissement.', 'agent', null, ['du', 'au'], 'json']],
        '/api/redevances/synthese' => ['get' => ['Tableau de bord financier', 'Dû, encaissé, reste, retard et pénalités ; répartition par statut, zone, type d\'établissement et mois ; montants à reverser. Filtre sur le début de période des avis.', 'agent', null, ['du', 'au'], 'json']],
        '/api/export/avis.csv' => ['get' => ['Export CSV des avis', 'Séparateur « ; », UTF-8 avec BOM (Excel).', 'agent', null, ['du', 'au', 'statut'], 'csv']],
        '/api/export/redevances.pdf' => ['get' => ['Synthèse financière en PDF', '', 'agent', null, ['du', 'au'], 'pdf']],
        '/api/export/repartitions/{id}/reversements.csv' => ['get' => ['Export CSV des reversements d\'une répartition', '', 'agent', null, [], 'csv']],
    ];

    public function __construct(private readonly OpenApiFactoryInterface $decore)
    {
    }

    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decore)($context);
        $paths = $openApi->getPaths();
        foreach (self::ROUTES as $chemin => $methodes) {
            $item = $paths->getPath($chemin) ?? new PathItem();
            foreach ($methodes as $methode => [$resume, $description, $role, $exemple, $query, $type]) {
                $parametres = [];
                if (str_contains($chemin, '{id}')) {
                    $parametres[] = new Parameter('id', 'path', 'Identifiant', true, schema: ['type' => 'integer']);
                }
                foreach ($query as $q) {
                    $parametres[] = new Parameter($q, 'query', $q === 'statut' ? 'a_emettre, emis, paye_partiellement, paye, en_retard ou annule' : 'Date AAAA-MM-JJ', false, schema: ['type' => 'string']);
                }
                $op = new Operation(
                    operationId: $methode.'_'.trim(preg_replace('/[^a-z0-9]+/i', '_', $chemin), '_'),
                    tags: [self::TAG],
                    responses: $this->reponses($type),
                    summary: $resume,
                    description: trim($description."\n\nRôle requis : ".($role === 'admin' ? 'administrateur' : 'agent (ou administrateur)').'.'),
                    parameters: $parametres,
                    requestBody: $exemple === null ? null : new RequestBody(
                        content: new \ArrayObject(['application/json' => new MediaType(schema: new \ArrayObject(['type' => 'object']), example: $exemple)]),
                        required: true,
                    ),
                );
                $item = $item->{'with'.ucfirst($methode)}($op);
            }
            $paths->addPath($chemin, $item);
        }

        return $openApi;
    }

    /** @return array<int|string, Response> */
    private function reponses(string $type): array
    {
        $ok = match ($type) {
            'pdf' => new Response('Document PDF', new \ArrayObject(['application/pdf' => new MediaType(schema: new \ArrayObject(['type' => 'string', 'format' => 'binary']))])),
            'csv' => new Response('Fichier CSV', new \ArrayObject(['text/csv' => new MediaType(schema: new \ArrayObject(['type' => 'string']))])),
            'vide' => new Response('Supprimé'),
            default => new Response('Succès', new \ArrayObject(['application/json' => new MediaType(schema: new \ArrayObject(['type' => 'object']))])),
        };

        return [
            $type === 'vide' ? '204' : '200' => $ok,
            '401' => new Response('Jeton absent ou expiré'),
            '403' => new Response('Rôle insuffisant'),
            '422' => new Response('Règle de gestion non respectée : {"detail": "message en français"}'),
        ];
    }
}
