# Déploiement des téléphones d'écoute sur le terrain

Ce guide s'adresse à l'équipe qui prépare et installe les téléphones dans les lieux (bars, maquis,
boîtes de nuit…). Il couvre le choix du matériel, la gestion de flotte (MDM), l'enrôlement, la pose
et le suivi de la couverture. Pour le fonctionnement de l'écoute hors ligne et des alertes, voir
[hors-ligne-et-surveillance.md](hors-ligne-et-surveillance.md).

## 1. Matériel

**Standardisez sur un ou deux modèles.** Un parc homogène se configure avec un seul profil MDM, se
dépanne avec les mêmes pièces et donne des niveaux sonores comparables d'un lieu à l'autre.

Critères de choix :

- Android 8.0 ou plus récent (l'appli exige l'API 26). Préférez un modèle de la liste *Android
  Enterprise Recommended* : l'enrôlement par QR code et le mode kiosque y sont fiables.
- Un micro correct, sans traitement agressif du bruit. Validez-le pendant le pilote : le taux de
  reconnaissance dans un vrai lieu compte plus que la fiche technique.
- Une **limite de charge à 80 %** dans les réglages de la batterie (« Protéger la batterie » sur
  Samsung, par exemple). Un téléphone branché en permanence à 100 % et au chaud gonfle en quelques
  mois. Si le modèle n'a pas cette option, choisissez-en un autre.
- 3 Go de RAM au moins, un double emplacement SIM utile si le réseau d'un opérateur est faible dans
  certains quartiers.

Achetez quelques téléphones de réserve pré-enrôlés : un échange sur place prend alors cinq minutes.

## 2. Gestion de flotte (MDM)

Gérez les téléphones avec Android Enterprise, via un MDM comme Headwind MDM (auto-hébergeable) ou
Scalefusion. Provisionnez chaque téléphone comme **appareil entièrement géré** : réinitialisez-le,
touchez six fois l'écran d'accueil, puis scannez le QR code du MDM.

### Politique à appliquer

| Réglage | Valeur |
|---|---|
| Applis | LAB REC seule, installée et mise à jour par le MDM |
| Mode tâche verrouillée (*lock task*) | LAB REC autorisée |
| Autorisations accordées d'office | micro, position, notifications |
| Optimisation de la batterie | LAB REC exemptée |
| Arrêt forcé, désinstallation, retour usine | interdits |
| Barre d'état, réglages | masqués, ou protégés par un code administrateur |
| Mises à jour système | fenêtre de nuit, hors heures d'ouverture |

### Configuration gérée de LAB REC

L'appli lit quatre clés de configuration gérée. Le MDM les affiche avec leur libellé français.

| Clé | Type | Effet |
|---|---|---|
| `serveur` | texte | Adresse du serveur, par ex. `https://labrec.exemple.ga`. Le champ est verrouillé sur le téléphone. |
| `codeEnrolement` | texte | Code créé dans le backoffice. Le téléphone s'enrôle seul, sans saisie. |
| `modeKiosque` | booléen | LAB REC devient l'écran d'accueil. L'écran est épinglé si l'appli est autorisée en lock task. Le bouton de déconnexion disparaît. |
| `demarrageAuto` | booléen | L'écoute démarre dès l'ouverture de l'appli, si le lieu est connu et le micro autorisé. |

Le mode kiosque implique le démarrage automatique. Les changements de configuration s'appliquent
sans redémarrer l'appli.

Le même code d'enrôlement n'est utilisé qu'une fois. Pour enrôler un lot, créez un code par téléphone
et poussez-le avec la configuration propre à chaque appareil. Si le MDM ne gère qu'une configuration
par groupe, faites saisir le code sur place (écran *Code d'enrôlement*).

## 3. Enrôlement et révocation

Chaque téléphone a son propre jeton, distinct des comptes agents. On peut le couper à tout moment
sans toucher aux autres.

1. Dans le backoffice, *Terrain › Appareils*, cliquez sur **Enrôler un téléphone** (administrateur).
2. Donnez un nom (« Téléphone 12 — Akanda »), le lieu d'installation si vous le connaissez, et une
   durée de validité : 1 h, 24 h, 7 jours ou 30 jours.
3. Le code s'affiche, par exemple `K7QM-3XPA`. Poussez-le par le MDM (clé `codeEnrolement`) ou
   saisissez-le dans l'appli, onglet **Code d'enrôlement**. Majuscules, espaces et tirets sont indifférents.
4. Le téléphone apparaît dans la liste avec le badge **Jeton propre**. S'il a reçu un lieu, il est
   prêt à écouter. Sinon, l'agent choisit le lieu sur le téléphone, une seule fois.

Un téléphone enrôlé est **attaché à son lieu**. L'appli n'affiche ni la liste des lieux ni de bouton
pour en changer, et le serveur refuse toute fenêtre envoyée pour un autre lieu. Pour le déplacer,
un administrateur change le *Lieu affecté* dans *Terrain › Appareils* (bouton Modifier). Le téléphone
l'apprend à son signal de vie suivant, dans la minute, et ses fenêtres partent alors pour le nouveau
lieu.

Le jeton vaut 30 jours. L'appli le renouvelle seule quand il lui reste moins de 15 jours, au
démarrage de l'écoute et toutes les 6 h. Un téléphone qui reste éteint plus de 30 jours doit être
ré-enrôlé.

Le jeton d'un téléphone n'ouvre que ce dont l'écoute a besoin : signal de vie, envoi des fenêtres,
index du catalogue, lecture de **son** lieu et de sa redevance. Il ne donne accès ni au backoffice
ni aux données des autres lieux : un téléphone volé ne livre pas l'annuaire des lieux.

Le **compte agent** sur le téléphone sert à autre chose : contrôles ponctuels d'un agent itinérant qui
passe d'un lieu à l'autre avec son propre téléphone, essais lors de l'installation, démonstrations.
L'agent choisit alors librement le lieu. Un téléphone posé à demeure doit toujours être enrôlé.

**Révoquer** (téléphone perdu, volé, retiré d'un lieu) : sur la ligne de l'appareil, bouton
**Révoquer**. Le téléphone est désactivé, tous ses jetons sont refusés immédiatement et un événement
« Téléphone révoqué » s'affiche en temps réel. Les fenêtres encore en file sur le téléphone restent
stockées localement. Pour le remettre en service, créez un nouveau code : le ré-enrôlement invalide
définitivement les anciens jetons.

Les codes non utilisés apparaissent dans la carte *Codes d'enrôlement* et peuvent être annulés.

La connexion avec un compte agent reste possible (onglet **Compte agent**) pour les tests et le
dépannage. En production, réservez-la aux téléphones des agents eux-mêmes.

## 4. Installation physique

- **Boîtier scellé et aéré.** Le téléphone ne doit pas pouvoir être retiré, débranché ou utilisé
  par le personnel. Prévoyez des ouïes d'aération et une ouverture en face du micro. La surchauffe
  (au-delà de 45 °C) déclenche une alerte.
- **Emplacement.** À portée de la sono sans être collé à une enceinte : une saturation du micro
  dégrade la reconnaissance. Évitez la cuisine, le soleil direct et le dessus d'un réfrigérateur.
- **Alimentation.** Câble court (moins de 1 m), fixé, sur une prise qui n'est pas coupée à la
  fermeture si possible. Le téléphone tient sur sa batterie pendant une coupure, puis l'alerte
  « batterie faible » prévient l'équipe.
- **Réseau.** Une carte SIM data dédiée, d'un opérateur bien reçu dans le lieu. N'utilisez pas le
  Wi-Fi du lieu : il est souvent coupé la nuit ou changé sans prévenir. Sans réseau, le téléphone
  compte hors ligne et envoie sa file d'attente au retour de la connexion. Mesurez la consommation
  réelle pendant le pilote pour dimensionner le forfait.
- **Étiquette.** Collez sur le boîtier le nom de l'appareil, tel qu'il apparaît dans le backoffice.

## 5. Heures d'ouverture et couverture

Renseignez les heures d'ouverture de chaque lieu (*Terrain › Lieux*, fiche du lieu). Une plage qui
finit avant de commencer passe minuit : 18:00 → 02:00 couvre la soirée et le début de nuit suivant.
Jusqu'à quatre plages par jour sont possibles.

La page *Terrain › Couverture* compare, pour chaque lieu, les minutes écoutées aux minutes
d'ouverture sur la période choisie :

| Taux | Lecture |
|---|---|
| 90 % et plus | Bien couvert |
| 60 % à 90 % | Couverture partielle : coupures de courant ou de réseau, téléphone arrêté tôt |
| Moins de 60 % | Couverture faible : à visiter |

Une minute compte comme couverte si un téléphone du lieu écoutait : signal de vie ou fenêtre envoyée,
y compris celles arrivées en différé après une coupure de réseau. Les minutes écoutées hors des
heures d'ouverture sont affichées à part. Elles signalent souvent des horaires à corriger. Un lieu
sans horaires n'a pas de taux.

## 6. Liste de contrôle

**Avant le départ**

- [ ] Téléphone provisionné dans le MDM, politique et configuration gérée appliquées
- [ ] Limite de charge à 80 % activée
- [ ] Code d'enrôlement créé, avec le nom et le lieu
- [ ] Lieu à jour dans le backoffice : coordonnées GPS, type, heures d'ouverture
- [ ] Carte SIM activée, forfait data en place

**Sur place**

- [ ] Téléphone enrôlé : badge *Jeton propre* dans *Appareils*
- [ ] Écoute démarrée, état *En écoute* dans le backoffice
- [ ] Musique du lieu reconnue dans les minutes qui suivent : *Diffusions*, ou carte *Compteur du téléphone*
- [ ] Boîtier fermé, câble fixé, étiquette posée
- [ ] Gérant informé : ne pas débrancher, qui appeler en cas de souci

**Chaque semaine**

- [ ] Page *Couverture* : lieux en dessous de 60 %
- [ ] Page *Appareils* : téléphones inactifs, alertes de surchauffe ou de batterie
