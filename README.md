# LAB REC — prototype

LAB REC compte combien de fois une œuvre musicale est diffusée dans les bars, snack-bars, maquis,
restaurants et boîtes de nuit du **Gabon**, pour faciliter le recouvrement des droits d'auteur par
l'organisme de gestion collective (le BUGADA, Bureau gabonais du droit d'auteur).

Un téléphone Android posé dans le lieu écoute en continu et calcule localement des **empreintes
acoustiques**. Aucun son ne quitte le téléphone. Le serveur compare ces empreintes au catalogue, puis
transforme les détections successives en **diffusions** comptées. Le backoffice présente ces
diffusions par titre, par lieu et par période, avec un export CSV et PDF. Le module **redevances**
calcule ce que chaque lieu doit selon des barèmes versionnés, suit les avis et les paiements, puis
répartit l'argent encaissé entre les ayants droit des œuvres diffusées.

```text
 Téléphone (android/)                 Serveur (backend/)                         Backoffice (backoffice/)
 ┌──────────────────────┐  empreintes ┌─────────────────────────────────┐  JWT  ┌───────────────────────┐
 │ micro → 12 s / 6 s   │ ──────────▶ │ POST /api/match                 │ ◀──── │ Angular 18 + Tabler   │
 │ FFT → pics → hashes  │  JSON+JWT   │  vote par décalage → œuvre      │       │ tableau de bord,      │
 │ file Room/WorkManager│             │  comptage → Diffusion           │       │ catalogue, redevances…│
 └──────────────────────┘             │ MP3 → ffmpeg → empreintes       │       └───────────────────────┘
                                      │  (Messenger, asynchrone)        │
                                      └──────────────┬──────────────────┘
                                                     ▼ PostgreSQL 16
```

| Dossier | Contenu |
|---|---|
| [android/](android/) | Appli Kotlin (Jetpack Compose, minSdk 26). Le module `:fingerprint` contient l'algorithme en Kotlin pur, testé sur la JVM. |
| [backend/](backend/) | Symfony 7.4 LTS, PHP 8.3, API Platform 4, Doctrine, LexikJWT, Messenger, Dompdf. |
| [backoffice/](backoffice/) | Angular 18 (composants standalone, signaux), Tabler, Leaflet. |
| [docker/](docker/) | Images PHP-FPM (avec ffmpeg) et Nginx (qui sert le backoffice compilé et relaie `/api`). |
| [docs/](docs/) | [Spécification de l'empreinte](docs/fingerprint-spec.md), vecteurs de test communs PHP/Kotlin, [module redevances](docs/redevances.md). |

---

## 1. Lancer le serveur et le backoffice (Docker)

Prérequis : Docker Desktop, ou Docker Engine avec Compose v2.

```bash
docker compose up -d --build
```

Le premier démarrage prend quelques minutes. Il compile le backoffice, installe les dépendances
PHP, génère les clés JWT, crée le schéma et les comptes, et ajoute 5 lieux de démonstration fictifs à Libreville et Port-Gentil.

| Adresse | |
|---|---|
| http://localhost:8080 | Backoffice |
| http://localhost:8080/api/docs | Documentation interactive de l'API (Swagger) |
| http://localhost:8080/api/sante | Vérification de l'état du service |

Comptes créés au premier démarrage (**à changer avant toute mise en production**) :

| Rôle | E-mail | Mot de passe | Droits |
|---|---|---|---|
| Administrateur | `admin@labrec.local` | `admin1234` | tout : catalogue, lieux, appareils, utilisateurs, réglages |
| Agent | `agent@labrec.local` | `agent1234` | consultation, statistiques, exports ; peut aussi connecter un téléphone de test (en production : code d'enrôlement) |

Services : `database` (PostgreSQL 16, exposé sur le port **5433** de l'hôte pour ne pas gêner un
PostgreSQL local), `php` (API), `worker` (calcul asynchrone des empreintes) et `nginx` (port 8080).

### Remplir le catalogue

**Avec de vrais morceaux.** Dans le backoffice, ouvrez *Catalogue*, puis *Nouvelle œuvre*. Saisissez
le titre, l'artiste, l'ISRC et les ayants droit, puis déposez le MP3. Le worker décode le fichier
avec ffmpeg et calcule les empreintes ; le statut passe à « Indexée » au bout de quelques secondes.
Formats audio acceptés : MP3, WAV, M4A, AAC, OGG, FLAC, OPUS, WMA (60 Mo maximum). Une vidéo (MP4, M4V, MOV,
MKV, WEBM, AVI, 3GP ; 200 Mo maximum) est aussi acceptée : le serveur en extrait la piste audio en M4A
avec ffmpeg et ne conserve pas la vidéo.

Pour importer un dossier entier, dont les fichiers sont nommés `Artiste - Titre.mp3` (vidéos comprises, converties de la même façon) :

```bash
docker compose cp ./mes-mp3 php:/tmp/mp3
docker compose exec php bin/console app:catalogue:importer /tmp/mp3
```

**Avec des morceaux de démonstration** (synthétiques, libres de droits) :

```bash
docker compose exec php bin/console app:demo:generer       # 6 titres de 2 min, indexés
```

Les WAV correspondants sont ensuite servis à l'adresse http://localhost:8080/demo/. Jouez-les sur une
enceinte près du téléphone pour tester la chaîne complète.

### Simuler un téléphone sans téléphone

Le script [backend/bin/simuler-telephone.php](backend/bin/simuler-telephone.php) joue une playlist
dans une « salle » simulée : réverbération, micro de téléphone et brouhaha. Le premier titre est
rejoué à la fin. Le script envoie ensuite à `/api/match` exactement ce qu'enverrait l'appli
(12 s d'écoute toutes les 6 s), puis affiche les diffusions comptées.

```bash
docker compose exec php php bin/simuler-telephone.php --url=http://nginx            # titres de démo
docker compose exec php php bin/simuler-telephone.php --url=http://nginx --snr=-3 /tmp/mp3/*.mp3
```

Résultat attendu : une diffusion par passage, et donc deux pour le titre rejoué.

### Fuseau horaire

Le prototype est réglé pour le Gabon : `APP_FUSEAU=Africa/Libreville` (UTC+1, sans heure d'été).
Les horodatages sont stockés en UTC. En revanche, les filtres de dates, les statistiques par jour
ou par heure, les exports CSV/PDF et le backoffice utilisent l'heure de Libreville, quel que soit
le fuseau de l'ordinateur qui les consulte. Pour un autre pays, changez `APP_FUSEAU` dans
`docker-compose.yml` ou dans `backend/.env`, ainsi que `FUSEAU` dans
`backoffice/src/app/core/fuseau.ts`.

### Tableau de bord et journal

La **carte des lieux** du tableau de bord a quatre couches : diffusions, couverture, impayés à ce jour
et état des téléphones, ce dernier mis à jour en direct. Les lieux proches sont regroupés ; un clic sur
un groupe zoome. Un clic sur un lieu ouvre sa fiche, avec des liens vers ses diffusions, ses avis et
sa couverture. La carte passe en plein écran, et sa légende signale les lieux sans coordonnées.

Le **journal des diffusions** se filtre par période, lieu, œuvre, artiste, origine et genre de
l'œuvre, type de lieu, ville, téléphone, confiance et durée minimales. On peut le restreindre aux
diffusions comptées et le trier par colonne. Les filtres restent dans l'adresse de la page, qu'on peut
donc partager. L'export CSV reprend les mêmes critères, ne contient que les diffusions comptées et
indique l'origine, le genre et la langue de chaque œuvre.

La carte **Répertoire diffusé** montre la part du national et de l'étranger, ainsi que les genres et
les langues les plus diffusés. Les œuvres non classées y apparaissent à part, en gris.

### Fiches lieu et œuvre

Un clic sur le nom d'un lieu (liste, carte, journal, couverture, appareils) ouvre sa **fiche**
(`/lieux/:id`). Elle présente, sur la période choisie :
- les diffusions par jour, les titres les plus diffusés et les heures de pointe ;
- la redevance (estimation de la période en cours et avis impayés) ;
- les téléphones affectés et la couverture jour par jour ;
- les dernières diffusions.

La **fiche d'une œuvre** (`/oeuvres/:id`) présente ses métadonnées, son classement, ses ayants droit
et l'état de ses clés. Elle montre aussi les lieux qui la diffusent, ses heures de diffusion, les
sommes déjà réparties (par ayant droit et par répartition, avec la part restée au compte d'attente) et
ses dernières diffusions.

### Référentiels

*Administration › Référentiels* gère trois listes : catégories de lieu (A, B, C au départ), genres
musicaux et langues. Le code d'une valeur est définitif, parce que les fiches le stockent ; seuls le
libellé, la description, l'ordre et l'état changent ensuite. Une valeur encore utilisée ne se supprime
pas : on la désactive, elle n'est plus proposée mais reste affichée sur les fiches qui l'ont. Les
barèmes « selon des critères » proposent les catégories actives. Chaque œuvre peut aussi recevoir une
origine (national ou étranger), un genre et une langue, dans son dialogue de modification.

### Réglages

Dans le backoffice, *Réglages* (administrateur) permet d'ajuster sans redémarrer :

| Réglage | Défaut | Rôle |
|---|---|---|
| Score minimal | 15 | nombre minimal d'empreintes concordantes pour reconnaître un titre |
| Marge sur le 2ᵉ candidat | 2,0 | le meilleur titre doit obtenir au moins ce multiple du score du suivant |
| Écart maximal | 45 s | au-delà de ce silence entre deux détections, on compte une nouvelle diffusion |
| Tolérance de durée | 30 s | si une diffusion dépasserait la durée du titre plus cette tolérance, le titre a été rejoué |
| Détections minimales | 2 | les diffusions vues moins de fois sont écartées des statistiques |
| Délai de paiement | 30 j | échéance d'un avis après son émission |
| Pénalité mensuelle | 2 % | par mois entamé après l'échéance, sur le principal restant dû |
| Plafond des pénalités | 20 % | du montant de l'avis |
| Frais de gestion | 15 % | retenus sur l'encaissé avant répartition aux ayants droit |
| Délai d'inactivité | 10 min | sans signal de vie pendant ce délai, un téléphone en écoute passe « inactif » et le backoffice est alerté |

### Redevances

Le menu *Redevances* du backoffice regroupe :

- **Synthèse** : dû, encaissé, reste et retards, avec le taux de recouvrement par mois, par zone et
  par type d'établissement, et les reversements par ayant droit. Exports CSV et PDF.
- **Avis & paiements** : génération des avis d'une période, émission (numéros `LR-AAAA-NNNNN`),
  PDF, enregistrement des paiements (agent) et annulation motivée (administrateur).
- **Répartitions** : brouillon recalculable, puis validation, de l'argent encaissé entre deux
  dates, après frais de gestion ; export des reversements en CSV.
- **Barèmes** : forfait, critères par tranches, à la diffusion ou mixte, avec majorations et
  réductions. Une version n'est jamais modifiée : on en crée une nouvelle.
- **Simulateur** : montant et détail du calcul pour un lieu, avec des hypothèses facultatives.

Les clés de répartition des œuvres se règlent dans *Catalogue › Clés de répartition*
(total = 100 %). La cloche du backoffice signale les avis en retard ; l'administrateur y
voit aussi les avis à émettre, la répartition à valider et les œuvres diffusées dont les clés sont
incomplètes. Le worker génère les avis du mois écoulé le 1ᵉʳ de chaque mois à 2 h et
recalcule les retards et pénalités chaque nuit à 3 h. Avec `LABREC_DEMO`, le conteneur installe
4 barèmes et 21 avis de démonstration (`app:demo:redevances`).

Les règles de calcul, l'API et les commandes sont décrites dans [docs/redevances.md](docs/redevances.md).

### Surveillance des téléphones en temps réel

Chaque téléphone en écoute envoie un signal de vie par minute, avec sa batterie, sa température,
son réseau, sa file d'attente et son niveau sonore. S'il se tait pendant le délai d'inactivité,
le worker le passe « inactif » et le hub **Mercure** (service `mercure`, relayé par Nginx sur
`/.well-known/mercure`) prévient aussitôt le backoffice :

- un toast s'affiche et la cloche se met à jour ;
- la page *Appareils* se rafraîchit ;
- une notification du navigateur s'affiche si elle est activée depuis la cloche.

Le téléphone signale aussi ses propres problèmes : micro muet, silence prolongé, surchauffe ou
batterie faible. Un arrêt volontaire de l'écoute ne déclenche pas d'alerte. La page *Appareils*
montre l'état, la santé et le journal de surveillance de chaque téléphone. Détails dans
[docs/hors-ligne-et-surveillance.md](docs/hors-ligne-et-surveillance.md).

### Enrôlement des téléphones et couverture

Un téléphone installé à demeure n'utilise pas de compte agent. Il reçoit son propre jeton, révocable,
grâce à un **code d'enrôlement** à usage unique : bouton *Enrôler un téléphone* dans *Terrain ›
Appareils*. Le code se saisit dans l'appli (onglet *Code d'enrôlement*) ou se pousse par un MDM. Le
bouton *Révoquer* coupe immédiatement tous les jetons d'un téléphone. Un téléphone enrôlé est attaché
à son lieu : il ne voit que lui et ne peut pas en changer, seul un administrateur le déplace. Le compte
agent sur le téléphone reste prévu pour les contrôles itinérants et les essais.

Les heures d'ouverture se règlent dans la fiche de chaque lieu. La page *Terrain › Couverture*
compare les minutes écoutées aux heures d'ouverture et classe les lieux du moins bien couvert au mieux
couvert. Le guide [docs/deploiement-terrain.md](docs/deploiement-terrain.md) couvre le matériel, le
mode kiosque, la configuration MDM et l'installation physique.

---

## 2. L'appli Android

### Construire l'APK

Prérequis : JDK 17 ou plus récent et le SDK Android (installé par Android Studio ; sinon, indiquez
`sdk.dir` dans `android/local.properties`).

```bash
cd android
./gradlew :app:assembleDebug          # Windows : gradlew.bat :app:assembleDebug
./gradlew :fingerprint:test           # tests de l'algorithme, dont la compatibilité avec le serveur
```

L'APK est créé ici : `android/app/build/outputs/apk/debug/app-debug.apk`. Pour qu'il propose
directement l'adresse de votre PC à la connexion, construisez-le avec
`./gradlew :app:assembleDebug -Plabrec.serveur=http://192.168.1.20:8080`, en remplaçant l'IP par celle du PC. On peut aussi ouvrir le
dossier `android/` dans Android Studio et cliquer sur ▶.

### Installer l'APK sur un téléphone

**Par câble USB (adb)**

1. Sur le téléphone, ouvrez *Paramètres → À propos du téléphone* et touchez 7 fois *Numéro de build*
   pour activer les options pour les développeurs.
2. Dans *Paramètres → Système → Options pour les développeurs*, activez le *Débogage USB*.
3. Branchez le téléphone et acceptez l'autorisation qu'il affiche.
4. Lancez :
   ```bash
   adb devices                                         # le téléphone doit apparaître
   adb install -r android/app/build/outputs/apk/debug/app-debug.apk
   ```

**Sans câble**

1. Copiez `app-debug.apk` sur le téléphone, par e-mail, WhatsApp, clé USB ou Google Drive.
2. Ouvrez le fichier sur le téléphone.
3. Autorisez « Installer des applis inconnues » pour l'application qui l'ouvre, quand Android le demande.

### Connecter l'appli au serveur

Sur l'écran de connexion, le champ **Serveur** prend l'une de ces valeurs :

| Situation | Adresse du serveur |
|---|---|
| Émulateur Android sur le même PC | `http://10.0.2.2:8080` (valeur par défaut) |
| Vrai téléphone sur le même Wi-Fi que le PC | `http://<IP du PC>:8080`, par ex. `http://192.168.1.20:8080` (`ipconfig` sous Windows, `ip a` sous Linux) |
| Serveur de production | `http://69.62.105.6:8080` (valeur par défaut de l'APK *release*) |

Sous Windows, il faut autoriser le port 8080 dans le pare-feu, dans une console administrateur :

```bat
netsh advfirewall firewall add rule name="LAB REC 8080" dir=in action=allow protocol=TCP localport=8080
```

Enrôlez le téléphone avec un code créé dans le backoffice (onglet **Code d'enrôlement**), ou
connectez-vous avec le compte **agent** (onglet **Compte agent**). Choisissez le lieu s'il n'a pas
été fixé par le code, puis touchez **Démarrer l'écoute**.
Accordez les autorisations demandées : micro, position et notifications. L'écoute continue écran
éteint ; une notification permanente l'indique et permet de l'arrêter.

Pour une écoute de plusieurs heures, ouvrez *Paramètres → Applis → LAB REC → Batterie* et choisissez
**Sans restriction**. Sinon, certains fabricants (Xiaomi, Tecno, Infinix, Samsung…) arrêtent le service.

Sans réseau, les empreintes sont mises en file d'attente sur le téléphone et envoyées automatiquement
au retour de la connexion. Le téléphone continue aussi de **compter hors ligne**. À la connexion, il
télécharge un index allégé du catalogue, puis le remet à jour au démarrage de l'écoute et toutes les 6 h.
Avec cet index, il reconnaît tout de suite les titres et les compte dans la carte *Compteur du
téléphone*. Ce résultat est provisoire : le serveur recompte toutes les fenêtres au retour du réseau
et fait foi. L'onglet *Historique* montre chaque fenêtre analysée et son statut.

L'appli se connecte avec un jeton de 30 jours, pour qu'un téléphone installé à demeure ne s'arrête
pas au bout d'une heure. Un téléphone enrôlé renouvelle seul son jeton avant l'expiration. Sur un
téléphone géré par un MDM, la configuration gérée peut imposer le serveur, fournir le code
d'enrôlement, activer le mode kiosque et démarrer l'écoute toute seule (voir
[docs/deploiement-terrain.md](docs/deploiement-terrain.md)). Elle prévient l'agent par une notification sonore en cas de micro muet,
de silence de plus de 15 min, de surchauffe, de batterie faible, ou si l'écoute s'est arrêtée sans
action de sa part.

Pour tester par câble USB, quand le téléphone et le PC ne sont pas sur le même réseau, lancez
`adb reverse tcp:8080 tcp:8080` et utilisez `http://127.0.0.1:8080` comme serveur.

L'écran d'écoute affiche aussi, en lecture seule, la **redevance du lieu** : l'estimation de la
période en cours (avec le détail du calcul), le statut du dernier avis et les impayés. Les paiements
se saisissent dans le backoffice.

---

## 3. Développer sans Docker

### Backend

Prérequis : PHP 8.3 (8.2 fonctionne) avec `pdo_pgsql`, `intl` et `zip`, Composer, PostgreSQL 16 et ffmpeg.

```bash
cd backend
composer install
# Adresse de la base dans .env.local, par ex. la base du docker-compose :
echo 'DATABASE_URL="postgresql://labrec:labrec@127.0.0.1:5433/labrec?serverVersion=16&charset=utf8"' > .env.local
php bin/console lexik:jwt:generate-keypair   # Windows/XAMPP : définir d'abord OPENSSL_CONF=C:\xampp\php\extras\openssl\openssl.cnf
php bin/console doctrine:migrations:migrate -n
php bin/console app:installer --demo
symfony serve --port=8080            # ou : php -S 127.0.0.1:8080 -t public
php bin/console messenger:consume async -vv      # dans un autre terminal (indexation des MP3)
```

Tests (34 tests, 1 à 2 min) : la preuve de reconnaissance sur extraits bruités, les règles de
comptage et un parcours complet de l'API sur une base `labrec_test`. Ce parcours est ignoré si la
base est injoignable ; pour la créer : `php bin/console doctrine:database:create --env=test`.

```bash
php bin/phpunit                       # tout
php bin/phpunit --exclude-group lent  # sans le test de reconnaissance
php bin/banc-empreinte 30 60          # banc de mesure élargi (30 titres, ~2 min sous Docker)
```

Commandes utiles :

| Commande | Rôle |
|---|---|
| `app:installer [--demo]` | crée les comptes initiaux et, avec `--demo`, des lieux |
| `app:demo:generer [--nb=6] [--duree=120]` | crée et indexe des titres synthétiques (WAV dans `public/demo/`) |
| `app:catalogue:importer <dossier>` | importe et indexe des fichiers nommés `Artiste - Titre.ext` |
| `app:indexer [id] [--toutes]` | recalcule les empreintes, de façon synchrone |
| `app:reconnaitre <fichier>` | reconnaît un enregistrement (par ex. capté au téléphone), fenêtre par fenêtre |
| `app:empreinte:vecteurs` | régénère `docs/test-vectors`, après toute modification de l'algorithme |

### Backoffice

Prérequis : Node 20 ou 22.

```bash
cd backoffice
npm install
npx ng serve           # http://localhost:4200 ; /api est relayé vers localhost:8080 (proxy.conf.json)
npx ng build           # dist/backoffice/browser
```

---

## 4. Comment ça marche

### L'empreinte acoustique

L'algorithme est du type « constellation » (Wang, 2003), identique côté téléphone (Kotlin) et côté
serveur (PHP). Les détails, les paramètres et les mesures sont dans
[docs/fingerprint-spec.md](docs/fingerprint-spec.md).

1. Le son est converti en mono 11 025 Hz, puis découpé en trames de 1 024 échantillons, avec un pas de 256 (23 ms).
2. Chaque trame passe par une FFT avec fenêtre de Hann, pour obtenir un spectrogramme en dB.
3. On garde les pics locaux du spectrogramme : un maximum sur ±10 fréquences et ±6 trames, nettement
   au-dessus du niveau moyen. Ces pics résistent bien au bruit et à l'égalisation.
4. Chaque pic est associé à 6 pics suivants proches. Chaque paire donne un hash de 24 bits
   (fréquence 1, fréquence 2, écart de temps), accompagné de l'instant où il apparaît.

Pour reconnaître un titre, le serveur cherche les hashes de la requête dans le catalogue et compte,
pour chaque titre, combien de hashes **distincts** tombent sur un même décalage temporel entre
l'extrait et le titre. Le bon titre produit un pic net ; le hasard produit des votes dispersés.
L'extrait est accepté si ce pic atteint le score minimal **et** dépasse nettement celui du 2ᵉ
candidat. Compter les hashes distincts évite qu'une boucle rythmique répétitive gonfle le score.

**Preuve** (test `RecognitionTest`, refaite à chaque `phpunit`) :
- 8 titres de 45 s sont indexés.
- 24 extraits de 10 s pris au hasard sont dégradés comme dans un bar : réverbération, micro de
  téléphone et brouhaha à +5, 0 et −3 dB de rapport signal/bruit. Les 24 sont reconnus, et leur
  position dans le titre est retrouvée à 0,02 s près.
- 8 titres absents du catalogue sont tous rejetés, ainsi que le brouhaha seul.

Le banc élargi (30 titres synthétiques très ressemblants) reconnaît 30/30 extraits à +5 dB, 29/30
à 0 et −3 dB et 25/30 à −6 dB. Sur 30 titres hors catalogue, une fenêtre isolée est faussement
reconnue, exactement au seuil ; elle est écartée des statistiques, qui exigent 2 détections.

Sur trois vrais titres du commerce joués dans la salle simulée à 0 dB, 60 fenêtres de musique sur
60 sont reconnues, aucune fenêtre de brouhaha ne l'est, et le comptage donne exactement les
4 diffusions attendues.

### Le comptage

Le téléphone envoie une fenêtre de 12 s toutes les 6 s, donc un titre de 4 min produit environ
40 détections. Le compteur les fusionne en **une seule diffusion**, par lieu et par titre :

- une détection qui chevauche une diffusion du même titre, ou qui arrive moins de 45 s après sa
  fin, la prolonge ; deux téléphones dans le même lieu ne comptent donc pas deux fois ;
- si la prolongation dépasserait la durée du titre plus 30 s, c'est que le titre a été **rejoué** :
  une nouvelle diffusion commence ;
- une détection arrivée en retard (file hors ligne) qui fait le pont entre deux diffusions les fusionne ;
- chaque fenêtre est identifiée par le couple (téléphone, instant de capture) : un renvoi après une
  coupure réseau n'est jamais compté deux fois.

Ces règles sont couvertes par `DiffusionCounterTest` (chevauchements, pauses, titre rejoué, A-B-A,
plusieurs téléphones, ordre d'arrivée mélangé, détections tardives).

---

## 5. Limites du prototype

- **Sécurité.** Le trafic passe en HTTP clair : l'appli l'autorise pour le test sur réseau local.
  En production, il faut du HTTPS, changer `APP_SECRET`, `JWT_PASSPHRASE`, `POSTGRES_PASSWORD` et
  les mots de passe initiaux, et signer l'APK avec une vraie clé (la version *release* utilise la clé de debug).
- **Seuils.** Les seuils ont été calibrés sur des signaux synthétiques. Il faut les recalibrer sur le
  vrai catalogue et sur des enregistrements faits dans de vrais lieux, pendant un pilote, depuis l'écran *Réglages*.
- **Angular 18.** La branche 18 n'a plus de correctifs ; `npm audit` signale des failles côté
  navigateur sans correctif sur cette version. Le cahier des charges impose Angular 18 ; pour la
  production, migrez vers une version maintenue (`ng update`).
- **Volume.** L'index des empreintes est une table PostgreSQL indexée sur le hash, ce qui convient
  jusqu'à quelques dizaines de milliers de titres. Au-delà, il faudra partitionner cette table ou
  utiliser un stockage clé-valeur dédié.
- **Couverture.** Un téléphone ne reconnaît que les titres présents au catalogue ; une version
  live ou un remix très différent de l'enregistrement indexé peut ne pas être reconnu.
