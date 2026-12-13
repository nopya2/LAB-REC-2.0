# Module redevances

Ce module calcule ce que chaque établissement doit pour la diffusion publique de musique. Il émet les avis de redevance et suit les paiements. Il répartit ensuite l'argent encaissé entre les ayants droit des œuvres diffusées.

Tous les montants sont stockés en **centimes**, dans des entiers. L'API les présente en unités de la devise (XAF par défaut). Les dates de période sont des jours calendaires du pays d'exploitation (`APP_FUSEAU`, Africa/Libreville par défaut).

## 1. Modèle de données

| Table | Rôle |
|---|---|
| `bareme` | Identité d'un barème : code, nom, actif. |
| `bareme_version` | Tarif applicable d'une date à une autre. Une version est **immuable**. Elle porte les types d'établissement, le mode de calcul, la périodicité, la devise et les montants. |
| `tranche_bareme` | Tranches du mode « critères ». Critères possibles : surface, nombre de places, zone, catégorie. Chaque tranche porte un montant et/ou un coefficient multiplicateur. |
| `coefficient_bareme` | Majoration ou réduction en %, sous condition : musique live, soirées, ouverture de nuit, saisonnier ou petite surface. |
| `lieu` (colonnes ajoutées) | Quartier, catégorie A/B/C, surface, places, indicateurs live/soirées/nuit/saisonnier, barème imposé éventuel. |
| `ayant_droit` | Personne ou société. Champs : code IPI, téléphone, e-mail, numéro mobile money. |
| `oeuvre_ayant_droit` | Clé de répartition d'une œuvre : un ayant droit, un rôle et une part en centièmes de point. Le total doit faire 10 000, soit 100 %. |
| `avis_redevance` | Un avis par lieu et par période. Il fige la version du barème, les caractéristiques du lieu, le nombre de diffusions et le détail du calcul. |
| `paiement` | Paiement en espèces, mobile money ou virement. Un paiement n'est jamais supprimé ; on l'annule avec un motif. |
| `repartition`, `repartition_ligne` | Distribution des encaissements, ligne par ligne : avis, œuvre, ayant droit, rôle, montant. |
| `journal_audit` | Toute création, modification ou suppression d'une donnée métier : qui, quand, et les valeurs avant et après. |
| `sequence_numero` | Compteur de numérotation des avis, verrouillé pendant l'attribution. |

La migration `Version20261211151940` convertit les ayants droit saisis auparavant en JSON sur les œuvres. Ils deviennent des fiches `ayant_droit` et des clés `oeuvre_ayant_droit`. Le `down()` reconstruit le JSON.

## 2. Règles de calcul

### Barème applicable

Le barème applicable à un lieu est le premier trouvé dans cet ordre :

1. le barème **imposé** sur la fiche du lieu, s'il y en a un ;
2. sinon, la version active dont les types d'établissement comprennent le type du lieu.

Un type d'établissement ne relève que d'un seul barème actif à une date donnée. L'API refuse les chevauchements, à la création d'une version comme à la réactivation d'un barème.

C'est la version en vigueur **le premier jour de la période** qui s'applique. Une nouvelle version doit commencer le premier jour d'une période. Elle clôt automatiquement la version précédente la veille. Elle ne peut pas commencer dans une période déjà facturée. Les avis existants ne sont donc jamais modifiés.

### Base, selon le mode

| Mode | Base |
|---|---|
| `forfait` | montant forfaitaire |
| `criteres` | somme des montants des tranches qui correspondent au lieu, multipliée par les coefficients des tranches correspondantes |
| `diffusion` | diffusions comptées × montant par diffusion |
| `mixte` | forfait minimum + max(0, diffusions − seuil) × montant par diffusion |

Précisions pour le mode `criteres` :

- Les bornes des tranches numériques sont incluses.
- Une zone désigne un quartier ou une ville, sans distinction de casse.
- Si un critère numérique n'est pas renseigné sur le lieu, aucune tranche ne s'applique et le calcul affiche un avertissement.

### Majorations et réductions

Les taux **s'additionnent** :

    total = base × (1 + Σ majorations − Σ réductions)

Le total n'est jamais négatif.

Par exemple, avec +25 % (live) et −30 % (saisonnier), le facteur vaut 0,95. Il ne vaut pas 1,25 × 0,70.

### Arrondis

- Chaque ligne du détail est arrondie au centime, demi vers le haut.
- Le total d'un avis est arrondi au franc. Une ligne « Arrondi au franc » rend compte de l'écart, si bien que la somme des lignes est toujours égale au total.
- Les partages (répartition) se font au franc, par la **méthode du plus fort reste**. La somme des parts retombe exactement sur le total.

### Diffusions comptées

On compte les diffusions dont le **début** tombe dans la période, en heure locale. Seules celles qui ont au moins `comptage.detections_min` détections sont prises en compte.

## 3. Avis de redevance

Un avis passe par les statuts suivants :

```
à émettre ──émission──▶ émis ──paiement──▶ payé partiellement ──▶ payé
                          │                       │
                          └────échéance passée────┴──▶ en retard ──paiement──▶ payé
à émettre / émis ──annulation (admin, motif)──▶ annulé
```

**Génération.** Le 1er de chaque mois à 02:00, la tâche planifiée génère les avis du mois précédent. On peut aussi la lancer avec `app:redevances:generer` ou `POST /api/avis/generer`. Elle crée les avis des périodes qui se terminent le dernier jour de ce mois :

- avis mensuels : chaque mois ;
- avis trimestriels : fin mars, juin, septembre et décembre ;
- avis annuels : fin décembre.

Un avis « à émettre » est recalculé si on relance la génération. Un avis émis n'est jamais recalculé.

**Émission.** L'émission attribue le numéro `LR-AAAA-NNNNN` : une séquence annuelle sans trou ni doublon. Elle fixe aussi l'échéance, à la date d'émission plus `facturation.delai_paiement_jours` jours.

**Paiements.** Un paiement ne peut pas dépasser le reste à payer, pénalités comprises. Un paiement déjà réparti aux ayants droit ne peut plus être annulé.

**Pénalités.** Chaque jour à 03:00, la tâche planifiée `app:redevances:relances` les recalcule. Elles valent :

    principal restant × facturation.penalite_taux_mensuel_pct × mois de retard entamés

Elles sont plafonnées à `facturation.penalite_plafond_pct` du montant de l'avis. Elles ne diminuent jamais et sont figées une fois l'avis soldé.

**Annulation.** Seul un admin peut annuler un avis, et il doit donner un motif. Le numéro reste attribué. Si l'avis a des paiements, il faut d'abord les annuler.

**Suppression d'un lieu.** Un lieu qui a des avis ne peut pas être supprimé : l'API répond 409. Il faut le désactiver.

## 4. Répartition aux ayants droit

On répartit l'argent **encaissé**, pas l'argent dû. Une répartition porte sur des dates de paiement « du / au ». Elle prend les paiements non annulés et pas encore répartis, puis procède ainsi :

1. Les frais de gestion (`repartition.frais_gestion_pct`, arrondis au franc) sont retenus sur le total encaissé.
2. Le net est partagé entre les avis, au prorata de ce que chacun a encaissé.
3. La part de chaque avis est partagée entre les œuvres, au prorata de leurs diffusions comptées dans **ce lieu** sur **la période de l'avis**.
   - Si le lieu n'a aucune diffusion, on utilise les diffusions de tous les lieux sur la période : c'est le **pot commun**.
   - S'il n'y en a nulle part, la part va au **compte d'attente**.
4. La part de chaque œuvre est partagée entre ses ayants droit selon les clés. Si les clés sont incomplètes, la part va au compte d'attente.
5. Les sommes en attente des œuvres dont les clés ont été complétées depuis sont **reprises** et versées.

Une répartition reste un brouillon recalculable jusqu'à sa validation. À la validation, ses paiements sont marqués comme répartis.

## 5. Rôles

| Action | Agent | Admin |
|---|:-:|:-:|
| Consulter barèmes, avis, paiements, répartitions, synthèse ; simuler ; exporter | ✔ | ✔ |
| Modifier les caractéristiques d'un lieu (tracé au journal) | ✔ | ✔ |
| Enregistrer un paiement | ✔ | ✔ |
| Créer un barème ou une version ; activer ou désactiver un barème | | ✔ |
| Générer, recalculer, émettre ou annuler un avis ; annuler un paiement | | ✔ |
| Gérer les ayants droit et les clés ; créer ou valider une répartition | | ✔ |
| Consulter le journal d'audit | | ✔ |

## 6. API

La documentation interactive est servie sur `/api/docs`, sous l'onglet « Redevances ». Les erreurs de gestion renvoient **422** avec `{"detail": "message en français"}`.

| Méthode et chemin | Rôle | Objet |
|---|---|---|
| `GET /api/baremes`, `GET /api/baremes/{id}` | agent | Barèmes et leurs versions (tranches, coefficients) |
| `POST /api/baremes` | admin | Créer un barème et sa première version |
| `POST /api/baremes/{id}/versions` | admin | Nouvelle version |
| `PATCH /api/baremes/{id}` | admin | Nom, description, actif |
| `GET /api/redevances/references` | agent | Listes de valeurs des formulaires |
| `POST /api/redevances/simuler` | agent | Simulateur (lieu + date → montant et détail) |
| `GET /api/lieux/{id}/redevance` | agent | Estimation de la période en cours et situation des avis (appli Android) |
| `GET/POST/PATCH/DELETE /api/ayants_droit` | agent (lecture), admin | Ayants droit |
| `GET/PUT /api/oeuvres/{id}/cles` | agent (lecture), admin | Clés de répartition (total = 100 %) |
| `GET /api/avis?statut=&lieu=&periodeDebut[after]=…` | agent | Avis, avec filtres |
| `POST /api/avis/generer` | admin | `{periode: "2026-11", lieu?, simulation?}` |
| `POST /api/avis/{id}/emettre`, `POST /api/avis/emettre {ids}` | admin | Émission |
| `POST /api/avis/{id}/recalculer`, `/annuler {motif}` | admin | Recalcul et annulation |
| `GET /api/avis/{id}/pdf` | agent | Avis PDF |
| `POST /api/avis/{id}/paiements` | agent | `{date, montant, moyen, reference?, commentaire?}` |
| `GET /api/paiements`, `POST /api/paiements/{id}/annuler {motif}` | agent, admin | Paiements |
| `GET /api/repartitions`, `POST /api/repartitions {du, au}` | agent, admin | Répartitions |
| `POST /api/repartitions/{id}/recalculer`, `/valider`, `DELETE /api/repartitions/{id}` | admin | Cycle d'une répartition |
| `GET /api/repartitions/{id}/lignes`, `/beneficiaires` | agent | Détail et montants par ayant droit |
| `GET /api/redevances/beneficiaires?du&au` | agent | Montants à reverser (répartitions validées) |
| `GET /api/redevances/synthese?du&au` | agent | Tableau de bord financier |
| `GET /api/export/avis.csv`, `/api/export/redevances.pdf`, `/api/export/repartitions/{id}/reversements.csv` | agent | Exports |
| `GET /api/journal?entite=&entiteId=&utilisateur=` | admin | Journal d'audit |

## 7. Commandes et tâches planifiées

```bash
php bin/console app:redevances:generer --periode=2026-11 [--lieu=3] [--simulation] [--emettre]
php bin/console app:redevances:relances [--date=2026-12-11]
php bin/console app:repartition:calculer --du=2026-11-01 --au=2026-11-30 [--valider]
php bin/console app:demo:redevances      # données de démonstration (idempotent)
```

Le worker Docker consomme `async` et `scheduler_default`, ce qui fait tourner les tâches planifiées (`App\Schedule`) :

- génération des avis le 1er du mois à 02:00 ;
- statuts et pénalités chaque jour à 03:00.

## 8. Réglages

| Clé | Défaut | Sens |
|---|---|---|
| `facturation.delai_paiement_jours` | 30 | Délai entre l'émission et l'échéance |
| `facturation.penalite_taux_mensuel_pct` | 2 | Pénalité par mois de retard entamé |
| `facturation.penalite_plafond_pct` | 20 | Plafond des pénalités, en % de l'avis |
| `repartition.frais_gestion_pct` | 15 | Frais de gestion retenus avant répartition |

## 9. Données de démonstration

Avec `LABREC_DEMO=1`, ou en lançant `app:demo:redevances`, la démonstration installe :

- les caractéristiques des 5 lieux de démo ;
- 4 barèmes :
  - **Débits de boissons** : critères, avec une v2 au 1er novembre 2026 ;
  - **Restauration & hôtellerie** : mixte ;
  - **Discothèques** : forfait trimestriel ;
  - **Commerces** : à la diffusion ;
- 10 œuvres et 7 ayants droit, tous fictifs. Une œuvre a des clés incomplètes (70 %), pour illustrer le compte d'attente.
- des diffusions synthétiques depuis juillet 2026. Le maquis n'a aucun appareil : il illustre le pot commun.
- des avis dans tous les statuts, avec leurs paiements ;
- une répartition validée et un brouillon.
