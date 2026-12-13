# Comptage hors ligne et surveillance des téléphones

Ce document décrit deux fonctions de LAB REC :

- le téléphone continue de **reconnaître et compter** les titres sans réseau ;
- le backoffice est **alerté en temps réel** quand un téléphone d'écoute cesse de fonctionner.

## 1. Comptage hors ligne

### Principe

Le serveur reste la référence. Chaque fenêtre d'écoute (12 s toutes les 6 s) part dans la file d'envoi du
téléphone, comme avant. Au retour du réseau, le serveur la reconnaît avec l'index complet et la compte.
Il est idempotent sur le couple (appareil, instant de capture) : une fenêtre n'est jamais comptée deux fois.

En plus, quand le serveur est injoignable, le téléphone reconnaît la fenêtre **tout de suite** avec un
index allégé du catalogue qu'il a téléchargé. Ce résultat est **provisoire**. Il sert à :

- afficher le titre à l'agent, marqué « reconnu hors ligne » ;
- alimenter le **compteur du téléphone** (écran Écoute), qui compte les diffusions du jour ;
- garder dans l'historique local le titre reconnu en attendant la confirmation du serveur.

Le compteur du téléphone applique les mêmes règles que le serveur :

- 45 s d'écart maximal entre deux détections ;
- tolérance de durée de 30 s : au-delà, le titre a été rejoué ;
- une détection tardive peut faire le pont entre deux diffusions et les fusionner.

Ces paramètres sont lus dans l'index, donc ils suivent les *Réglages*. Le compteur garde 30 jours.

### Index allégé

`GET /api/catalogue/index-local` (rôle agent) renvoie l'index binaire, compressé en gzip.

- Le téléphone renvoie la version qu'il a déjà (`If-None-Match`). Si le catalogue n'a pas changé, le
  serveur répond 304, sans contenu.
- La version est une empreinte md5 de la liste des œuvres indexées et des réglages de reconnaissance et
  de comptage. Elle change donc quand on ajoute ou réindexe un titre, ou quand on modifie un seuil.
- Le serveur garde le fichier construit dans `var/storage/index-local/`. Il le reconstruit à la première
  demande qui suit un changement.

Le téléphone vérifie l'index :

- à la connexion ;
- au démarrage de l'écoute ;
- toutes les 6 h quand il a du réseau (WorkManager).

Un index illisible, ou construit pour une autre version de l'algorithme, est refusé. L'ancien fichier
est alors conservé.

**Échantillonnage.** Pour rester léger, l'index ne garde qu'une empreinte sur deux. Une empreinte est
gardée si `((h ^ (h >> 6) ^ (h >> 15)) % 2) == 0`. Le téléphone applique la même règle aux empreintes de
l'extrait, donc les correspondances restent alignées. Le score local vaut à peu près la moitié du score
serveur, d'où un seuil local de `max(5, ⌈scoreMin / 2⌉)`, soit 8 avec le réglage par défaut de 15. La
marge sur le 2ᵉ candidat ne change pas.

Les vecteurs de test partagés vérifient que PHP et Kotlin gardent exactement les mêmes empreintes :

| Fichier | Empreintes | Gardées |
|---|---|---|
| `query-hashes.txt` | 2211 | 1067 |
| `reference-7.txt` | 4739 | 2445 |
| `reference-3.txt` | 5117 | 2489 |
| `reference-11.txt` | 5818 | 2898 |

Sur l'extrait de test, la reconnaissance locale retrouve le titre 7 avec un score de 37, au bon décalage.

**Format** (petit-boutiste) :

```
En-tête (40 octets)
  "LRIX" | format i32 (=1) | algoVersion i32 | facteur i32 | scoreMin local i32
  | margeMin f32 | ecartMax s i32 | tolérance s i32 | nbOeuvres i32 | nbEntrees i32
Œuvres (nbOeuvres fois)
  id i32 | durée s i32 (0 = inconnue) | titre (u16 longueur + UTF-8) | artiste (idem)
Entrées (nbEntrees fois), triées par hash
  hash u32 | trame u16 | rang de l'œuvre u16
```

8 octets par entrée. Un titre de 4 min donne environ 2 500 entrées une fois échantillonné, soit environ
20 Ko avant compression.

### Code

| Côté | Fichier |
|---|---|
| Serveur | `backend/src/Catalogue/IndexLocal.php`, `Controller/IndexLocalController.php` |
| Téléphone, logique pure testée sur JVM | `android/fingerprint/.../IndexLocal.kt`, `ReconnaisseurLocal.kt`, `CompteurLocal.kt`, `HorsLigneTest.kt` |
| Téléphone, appli | `android/app/.../horsligne/CatalogueLocal.kt`, table Room `diffusion_locale` (base v2, migration automatique) |

## 2. Surveillance en temps réel

### Signal de vie

Pendant l'écoute, le téléphone envoie chaque minute `POST /api/appareils/signal` avec :

- la batterie et la charge ;
- la température de la batterie ;
- le réseau (`wifi`, `mobile`, `ethernet`, `aucun`) ;
- les fenêtres en attente d'envoi ;
- le niveau sonore, instantané et moyen sur la minute ;
- la position ;
- l'alerte locale en cours, s'il y en a une.

Quand l'agent arrête l'écoute, le téléphone envoie un dernier signal avec `ecouteActive = false`.
L'appareil passe alors « écoute arrêtée », sans alerte.

Le téléphone se connecte avec l'en-tête `X-LabRec-Client: android`. Il reçoit ainsi un jeton de 30 jours
(`JWT_TTL_APPAREIL`), alors que le backoffice garde des jetons d'une heure. Sans cela, le téléphone
cesserait d'envoyer au bout d'une heure et serait vu comme inactif.

### États d'un appareil

| État | Signification |
|---|---|
| `inconnu` | jamais de signal de vie (ancienne version de l'appli) |
| `actif` | signal reçu depuis moins que le délai d'inactivité |
| `inactif` | plus de signal depuis `surveillance.delai_inactivite_min` minutes (10 par défaut, réglable dans *Réglages › Surveillance des appareils*) |
| `arrete` | écoute arrêtée par l'agent |

Le worker vérifie les appareils chaque minute (`VerifierAppareils`, symfony/scheduler). Il compte le délai
avec l'heure du serveur, donc une horloge de téléphone fausse ne change rien.

Le journal (`GET /api/evenements-appareils`, filtres `appareil`, `type`, `createdAt`) enregistre les
événements suivants :

| Événement | Quand |
|---|---|
| `demarre` | écoute lancée |
| `arrete` | écoute arrêtée par l'agent |
| `inactif` | plus de signal |
| `retabli` | signal revenu, avec la durée de la coupure et le nombre de fenêtres gardées hors ligne |
| `alerte` | problème signalé par le téléphone |
| `alerte_levee` | problème résolu |

### Alertes au backoffice

Chaque événement est publié sur le hub **Mercure** (sujet `https://labrec.local/appareils`, mises à jour
privées).

1. Après la connexion, le backoffice appelle `POST /api/temps-reel/abonnement`. L'API pose un cookie
   `mercureAuthorization`, valable 12 h et limité au chemin `/.well-known/mercure`. Le backoffice ouvre
   ensuite un `EventSource` sur `/.well-known/mercure?topic=…`. Nginx relaie ce chemin vers le hub, sur
   la même origine.
2. À chaque événement, le backoffice :
   - affiche un toast cliquable vers *Appareils* ;
   - met à jour la cloche ;
   - rafraîchit la page *Appareils* si elle est ouverte ;
   - affiche une notification du navigateur si l'onglet est en arrière-plan et que l'utilisateur l'a
     autorisée (bouton *Activer* dans la cloche).
3. La cloche affiche aussi, par interrogation chaque minute, les appareils inactifs et les alertes en
   cours. Elle sert de secours si le hub est arrêté.

Le bundle est réglé en `protocol_version: '0.x'` : paramètre `topic` et cookie sans préfixe `__Secure-`.
Ce réglage fonctionne aussi en HTTP sur le réseau local du prototype. En production, avec HTTPS, le
cookie prend l'attribut `Secure`. Changez alors `MERCURE_JWT_SECRET` (32 caractères au moins).

### Alertes sur le téléphone

Le téléphone prévient aussi l'agent sur place, par une notification sur le canal « Alertes d'écoute »,
importance haute. La même alerte est envoyée au backoffice dans le signal de vie suivant.

| Alerte | Déclencheur |
|---|---|
| Micro muet | signal numériquement nul pendant 1 min (micro pris par une autre appli ou coupé) |
| Silence prolongé | rien d'audible pendant 15 min |
| Surchauffe | batterie à 45 °C ou plus |
| Batterie faible | 15 % ou moins, sans chargeur |
| Micro indisponible | l'écoute ne peut pas démarrer |
| Écoute arrêtée (chien de garde) | l'agent avait lancé l'écoute mais la boucle ne tourne plus depuis 3 min ; vérifié toutes les 15 min, minimum imposé par WorkManager |

## 3. Passage à l'échelle

Les recommandations pour un parc de téléphones installés à demeure sont en place. Le guide
[deploiement-terrain.md](deploiement-terrain.md) les détaille.

| Recommandation | État |
|---|---|
| Appareils dédiés en mode kiosque | Configuration gérée (clés `serveur`, `codeEnrolement`, `modeKiosque`, `demarrageAuto`), appli d'accueil, épinglage de l'écran si le MDM l'autorise, démarrage automatique de l'écoute |
| Un identifiant révocable par téléphone | Codes d'enrôlement à usage unique créés dans *Appareils*, jeton propre de 30 jours renouvelé seul, révocation immédiate |
| Matériel standardisé | Critères de choix et limite de charge à 80 % : voir le guide, section 1 |
| Santé et couverture | Santé dans le signal de vie ; heures d'ouverture par lieu et page *Couverture* (heures couvertes / heures d'ouverture) |
| Installation physique | Boîtier, câble, carte SIM data : voir le guide, section 4 |

### Couverture

La table `couverture` garde, pour chaque lieu et chaque heure (UTC), un masque de 60 bits : un bit
par minute écoutée. Deux sources la remplissent :

- le **signal de vie** marque la minute courante, ou tout l'intervalle depuis le signal précédent
  s'il date de moins de 150 s et que le téléphone écoutait déjà ;
- chaque **fenêtre envoyée** marque `[captureLe, captureLe + durée[`, ce qui compte aussi les
  fenêtres arrivées en différé après une coupure de réseau.

L'écriture est un `INSERT … ON CONFLICT DO UPDATE SET minutes = minutes | nouvelles` : rejouer un
envoi ne compte jamais deux fois la même minute. `GET /api/stats/couverture?du&au&lieu` croise ces
minutes avec les heures d'ouverture du lieu, exprimées en heure de Libreville.
