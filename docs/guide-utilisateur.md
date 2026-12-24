# Guide utilisateur LAB REC

*Comptage des diffusions musicales et gestion des redevances de droit d'auteur — Gabon*

Version du prototype — décembre 2026

## 1. À quoi sert LAB REC

LAB REC compte combien de fois chaque œuvre musicale est diffusée dans les bars, snack-bars, maquis, restaurants et boîtes de nuit. Ces comptages servent à calculer ce que chaque établissement doit au titre du droit d'auteur, puis à reverser l'argent encaissé aux ayants droit des œuvres réellement diffusées.

Le système comprend trois éléments :

- **Le téléphone d'écoute.** Un téléphone Android posé dans l'établissement écoute la musique diffusée. Il ne fait **aucun enregistrement** : il calcule sur place une « empreinte » mathématique du son, que l'on ne peut pas retransformer en musique ou en paroles. Seules ces empreintes partent vers le serveur.
- **Le serveur.** Il compare les empreintes au catalogue des œuvres. Quand un titre est reconnu plusieurs fois de suite, il compte **une diffusion**.
- **Le backoffice.** C'est le site web utilisé par les équipes. On y consulte les diffusions, on gère le catalogue, les lieux et les téléphones, et on suit les redevances jusqu'à la répartition aux ayants droit.

> **Bon à savoir.** Un titre joué deux fois de suite compte pour deux diffusions. Deux téléphones dans la même salle ne comptent pas deux fois le même passage. Un titre absent du catalogue n'est pas compté.

## 2. Qui fait quoi

| Profil | Accès | Usage typique |
|---|---|---|
| **Administrateur** | Tout le backoffice | Catalogue, ayants droit et clés, lieux, téléphones, barèmes, émission des avis, répartitions, utilisateurs, référentiels, réglages |
| **Agent** | Consultation et exports, gestion des lieux, saisie des paiements | Suivi des lieux, encaissements, contrôles sur le terrain avec son propre téléphone |
| **Téléphone enrôlé** | Appli Android uniquement, pour un seul lieu | Écoute permanente dans un établissement |

Un téléphone installé à demeure ne se connecte pas avec un compte agent. Il est **enrôlé** avec un code à usage unique (voir la partie 8). Il reste alors attaché à son lieu et seul un administrateur peut le déplacer.

## 3. Se connecter au backoffice

1. Ouvrez l'adresse du backoffice dans un navigateur récent (Chrome, Edge, Firefox).
2. Saisissez votre adresse e-mail et votre mot de passe, puis cliquez sur **Se connecter**.

![Écran de connexion](images/guide/00-connexion.png)

La session reste ouverte sur cet ordinateur. Pour vous déconnecter ou changer votre mot de passe, cliquez sur votre nom en haut à droite.

En haut à droite se trouvent aussi :

- le bouton **thème clair / sombre** ;
- la **cloche** des notifications : avis en retard et, pour l'administrateur, avis à émettre, répartition à valider, œuvres dont les clés sont incomplètes et téléphones inactifs. Depuis la cloche, vous pouvez aussi activer les notifications du navigateur.

### Le menu

| Rubrique | Pages |
|---|---|
| Tableau de bord | Vue d'ensemble, carte des lieux, répertoire diffusé |
| Diffusions | Journal détaillé de chaque diffusion |
| Catalogue | Œuvres, Ayants droit, Clés de répartition |
| Terrain | Lieux, Appareils, Couverture |
| Redevances | Synthèse, Avis & paiements, Répartitions, Barèmes, Simulateur |
| Administration | Utilisateurs, Réglages, Référentiels, Journal d'audit |

Toutes les dates et heures sont affichées à l'heure de Libreville, quel que soit le réglage de votre ordinateur.

## 4. Le tableau de bord

![Tableau de bord](images/guide/01-tableau-de-bord.png)

**Filtrer.** Choisissez une période (*Du*, *Au*) ou un raccourci (**7 jours**, **30 jours**, **Ce mois**, **Cette année**), et éventuellement un lieu. Toute la page se met à jour.

**Les chiffres clés.** Diffusions comptées, œuvres distinctes, lieux avec diffusions, heures de musique identifiée et part des fenêtres d'écoute reconnues.

**Les graphiques.**

- *Top des titres* et *Diffusions par lieu* : cliquez sur un nom pour ouvrir sa fiche.
- *Diffusions dans le temps* : évolution jour par jour ; survolez une barre pour voir sa valeur.
- *Répertoire diffusé* : part des œuvres nationales et étrangères, genres et langues les plus diffusés. Les œuvres pas encore classées apparaissent en gris ; le lien **Classer les œuvres** mène au catalogue.

**La carte des lieux.** Elle a quatre couches, à choisir dans le coin de la carte :

| Couche | Ce qu'elle montre |
|---|---|
| Diffusions | Nombre de diffusions par lieu sur la période |
| Couverture | Part des heures d'ouverture réellement écoutées |
| Impayés | Montant restant dû par lieu à ce jour |
| Téléphones | État des téléphones, mis à jour en direct |

Les lieux proches sont regroupés : cliquez sur un groupe pour zoomer. Un clic sur un lieu ouvre une fiche résumée avec des liens vers ses diffusions, ses avis, sa couverture et sa fiche complète. Le bouton plein écran agrandit la carte.

**Exporter.** **Export CSV** télécharge les diffusions comptées de la période (lisible dans Excel). **Rapport PDF** produit un rapport imprimable.

## 5. Le journal des diffusions

![Journal des diffusions](images/guide/08-diffusions.png)

Chaque ligne est une diffusion : date et heure, œuvre, artiste, lieu, téléphone, durée, nombre de détections et niveau de confiance. Les noms de lieu et d'œuvre sont cliquables.

**Filtres disponibles :** période, lieu, œuvre, artiste, origine de l'œuvre (national ou étranger), genre, type de lieu, ville, téléphone, confiance minimale et durée minimale. Les filtres moins courants sont dans **Plus de filtres**. Cochez *Comptées seulement* pour retirer les passages trop brefs (moins de 2 détections par défaut), qui ne comptent pas dans les statistiques.

**Trier.** Cliquez sur l'en-tête d'une colonne ; un second clic inverse l'ordre.

**Partager une recherche.** Les filtres sont enregistrés dans l'adresse de la page : copiez-la et envoyez-la à un collègue, il verra la même liste.

**Effacer les filtres** remet la liste à zéro. **Export CSV** télécharge la liste avec les mêmes critères ; il contient aussi l'origine, le genre et la langue de chaque œuvre.

## 6. Le catalogue des œuvres

![Catalogue](images/guide/02-catalogue.png)

Le catalogue contient les œuvres que les téléphones peuvent reconnaître. **Une œuvre absente du catalogue n'est jamais comptée.**

### Ajouter une œuvre

1. Cliquez sur **Nouvelle œuvre**.
2. Saisissez le titre, l'artiste, l'album et l'ISRC s'ils sont connus.
3. Classez l'œuvre dans la section *Classement du répertoire* : **origine** (national ou étranger), **genre** et **langue**. Si l'ISRC commence par « GA », l'appli propose « National ».
4. Déposez le fichier audio (MP3, WAV, M4A, OGG, FLAC…). Vous pouvez aussi déposer une vidéo (MP4, MOV, MKV, WEBM…) : seule sa piste audio est conservée.
5. Cliquez sur **Enregistrer**.

![Dialogue Nouvelle œuvre](images/guide/20-nouvelle-oeuvre.png)

Le serveur calcule alors les empreintes de l'œuvre. Son statut passe de *En attente* à *Indexation…*, puis à *Indexée* en quelques secondes. Une œuvre *Sans audio* n'est pas reconnaissable tant qu'on ne lui a pas donné de fichier ; une œuvre en *Erreur* peut être relancée.

**Rechercher et filtrer.** Les champs *Titre…* et *Artiste…* filtrent la liste au fil de la saisie. Les filtres *Origine* et *Genre* aident à repérer les œuvres pas encore classées.

### La fiche d'une œuvre

Cliquez sur le titre d'une œuvre pour ouvrir sa fiche.

![Fiche d'une œuvre](images/guide/03-oeuvre.png)

Elle présente, sur la période choisie :

- les diffusions par jour et les **lieux qui la diffusent le plus** ;
- ses **heures de diffusion**, selon le jour de la semaine et l'heure ;
- sa fiche : métadonnées, classement, ayants droit et état des clés de répartition ;
- les **revenus déjà répartis**, par répartition validée, avec la part restée au compte d'attente ;
- ses dernières diffusions.

### Ayants droit et clés de répartition

*Catalogue › Ayants droit* liste les auteurs, compositeurs, interprètes, éditeurs et producteurs, avec leur code IPI et leurs coordonnées de paiement (numéro mobile money, téléphone, e-mail). Cliquez sur **Nouvel ayant droit** pour en ajouter un.

*Catalogue › Clés de répartition* indique, pour chaque œuvre, la part de chaque ayant droit. **Le total doit faire exactement 100 %.** Le bouton **Compléter à 100 %** attribue le reste à la dernière ligne. Tant que les clés d'une œuvre sont incomplètes, les sommes qui lui reviennent restent au compte d'attente ; elles sont reversées à la répartition suivante, une fois les clés complétées.

![Clés de répartition](images/guide/15-cles.png)

## 7. Les lieux

![Liste des lieux](images/guide/04-lieux.png)

### Créer ou modifier un lieu

Cliquez sur **Nouveau lieu**, ou sur le crayon d'un lieu existant. Renseignez :

- **l'identité** : nom de l'établissement, type (bar, maquis, restaurant…), ville, quartier, adresse et exploitant ;
- **la position** : latitude et longitude, pour l'afficher sur la carte ;
- **les caractéristiques** utilisées par les barèmes : catégorie, surface, places assises et particularités ;
- **le barème**, seulement pour imposer un barème particulier à ce lieu ;
- **les heures d'ouverture**, jour par jour. Le bouton *Lundi sur tous les jours* recopie les horaires du lundi.

Les heures d'ouverture servent à mesurer la couverture d'écoute (partie 8). Un lieu qui a déjà des avis ne peut pas être supprimé : désactivez-le.

### La fiche d'un lieu

Cliquez sur le nom d'un lieu, depuis n'importe quelle page, pour ouvrir sa fiche.

![Fiche d'un lieu](images/guide/05-lieu.png)

Sur la période choisie (7, 30 ou 90 jours, ou des dates précises), elle présente :

- les chiffres clés : diffusions, œuvres, heures de musique, couverture et impayés ;
- les diffusions par jour et les **titres les plus diffusés** ;
- la fiche : mini-carte, adresse, exploitant, catégorie, surface, places et heures d'ouverture ;
- les **heures de pointe**, selon le jour de la semaine et l'heure ;
- la **redevance** : estimation de la période en cours et avis impayés ;
- les **téléphones** affectés au lieu et leur état ;
- la **couverture d'écoute** jour par jour et les dernières diffusions.

Les boutons du haut mènent au **Journal** filtré sur ce lieu, au **Simulateur** de redevance et à la modification de la fiche.

## 8. Les téléphones d'écoute

### Suivre les téléphones

*Terrain › Appareils* liste tous les téléphones : lieu, état, batterie, température, réseau, nombre d'envois en attente et dernier signal.

![Appareils](images/guide/06-appareils.png)

Chaque téléphone en écoute envoie un **signal de vie** chaque minute. Ses états possibles :

| État | Signification |
|---|---|
| En écoute | Le téléphone écoute et envoie ses empreintes |
| Inactif | Aucun signal depuis le délai réglé (10 min par défaut) : batterie vide, appli arrêtée, téléphone éteint ou volé |
| Écoute arrêtée | L'écoute a été arrêtée volontairement ; pas d'alerte |
| Jamais suivi | Le téléphone n'a encore envoyé aucun signal de vie |

Le téléphone signale aussi ses propres problèmes : micro muet, silence prolongé, surchauffe ou batterie faible. Ces alertes apparaissent dans son journal de surveillance.

Quand un téléphone devient inactif, un message s'affiche aussitôt dans le backoffice et la cloche se met à jour. Le bouton *Historique de surveillance* d'une ligne montre le journal de ce téléphone.

### Enrôler un téléphone

L'enrôlement donne au téléphone son propre accès, sans compte agent.

1. Dans *Terrain › Appareils*, cliquez sur **Enrôler un téléphone**.
2. Donnez un nom au téléphone (par exemple « Téléphone 12 — Akanda »), choisissez son **lieu d'installation** et la durée de validité du code.
3. Cliquez sur **Créer le code**. Un code de 8 caractères s'affiche ; le bouton à côté permet de le copier.
4. Sur le téléphone, touchez **Enrôler ce téléphone**, saisissez l'adresse du serveur et le code, puis validez.

![Enrôler un téléphone](images/guide/21-code-enrolement.png)

Le code ne sert qu'une fois. Les codes en cours apparaissent dans la carte *Codes d'enrôlement*, où l'on peut aussi les annuler.

> **Un téléphone enrôlé est attaché à son lieu.** Il ne voit que ce lieu et ne peut pas en changer. Pour le déplacer, un administrateur modifie le *lieu affecté* du téléphone dans *Appareils* ; le téléphone suit le changement dans la minute, sans nouvel enrôlement.

### Révoquer un téléphone

En cas de perte ou de vol, cliquez sur le bouton *Révoquer le jeton du téléphone* (clé barrée) sur sa ligne, puis confirmez. Ses accès sont coupés immédiatement et ses envois sont refusés. Pour le remettre en service, enrôlez-le avec un nouveau code.

### La couverture d'écoute

*Terrain › Couverture* compare, jour par jour, les minutes réellement écoutées aux heures d'ouverture de chaque lieu. Les lieux sont classés du moins bien couvert au mieux couvert : commencez par le haut de la liste.

![Couverture d'écoute](images/guide/07-couverture.png)

Une couverture faible signale un téléphone souvent éteint, déplacé, mal placé ou coupé par l'économiseur de batterie. Un lieu sans heures d'ouverture affiche « horaires non renseignés ».

## 9. L'appli Android

### Installer l'appli

Sur le téléphone, ouvrez **http://69.62.105.6:8080/aide/** et touchez **Télécharger l'APK**. Ouvrez le fichier ; si Android le demande, autorisez le navigateur à installer des applications inconnues, puis touchez **Installer**. Pour une mise à jour, installez la nouvelle version par-dessus l'ancienne. Sur un parc de téléphones, l'appli est plutôt installée par la gestion de flotte (MDM). La même page donne accès à ce guide, et un lien y mène depuis la page de connexion du backoffice.

### Premier démarrage

L'écran de connexion propose deux onglets :

- **Code d'enrôlement**, pour un téléphone installé à demeure : vérifiez l'adresse du serveur (http://69.62.105.6:8080, déjà remplie), saisissez le code créé dans le backoffice, puis touchez **Enrôler ce téléphone**. Le lieu est fixé par le code.
- **Compte agent**, pour un contrôle ponctuel, un essai ou une démonstration : saisissez votre e-mail et votre mot de passe, puis choisissez le lieu dans la liste (la recherche porte sur le nom et la ville).

Acceptez ensuite les autorisations demandées : micro, position et notifications.

### Écouter

Touchez **Démarrer l'écoute**. L'écoute continue écran éteint ; une notification permanente l'indique et permet de l'arrêter.

L'onglet **Écoute** affiche :

- le lieu ; « Affecté par l'administrateur » sur un téléphone enrôlé, ou un bouton **Changer** pour un agent ;
- le dernier titre reconnu et le niveau sonore ;
- le *Compteur du téléphone — aujourd'hui* ;
- les envois *En attente d'envoi* ;
- la **redevance du lieu**, en lecture seule : estimation de la période en cours, dernier avis et total impayé.

L'onglet **Historique** montre chaque fenêtre d'écoute analysée et son résultat.

### Sans réseau

Le téléphone continue d'écouter. Ses empreintes sont gardées et envoyées automatiquement au retour du réseau, sans jamais être comptées deux fois. Grâce à un index allégé du catalogue, il reconnaît déjà les titres hors ligne (*Reconnu sur le téléphone (hors ligne)*). Ce comptage est provisoire : le serveur recompte tout au retour du réseau, et c'est son résultat qui fait foi.

### Alertes et bonnes pratiques

Le téléphone sonne et affiche une notification en cas de micro muet, de silence de plus de 15 minutes, de surchauffe, de batterie faible, ou si l'écoute s'est arrêtée sans action de l'utilisateur.

Pour une écoute de plusieurs heures :

- branchez le téléphone sur secteur ;
- placez-le à l'abri de la chaleur et des liquides, à portée des enceintes ;
- dans *Paramètres › Applis › LAB REC › Batterie*, choisissez **Sans restriction**. Sinon, certains fabricants arrêtent l'appli au bout de quelques heures. L'appli affiche un avertissement *Optimisation de la batterie active* tant que ce n'est pas fait.

Le guide [deploiement-terrain.md](deploiement-terrain.md) détaille le matériel, le mode kiosque et la gestion de flotte.

## 10. Les redevances

Le cycle complet est le suivant : un **barème** fixe le montant dû par chaque lieu ; un **avis** est émis par période ; les **paiements** sont enregistrés ; une **répartition** partage l'argent encaissé entre les ayants droit.

### Les barèmes

*Redevances › Barèmes* (administrateur). Chaque barème couvre un ou plusieurs types d'établissement et a une périodicité : mensuelle, trimestrielle ou annuelle.

![Barèmes](images/guide/12-baremes.png)

Il existe quatre modes de calcul :

| Mode | Calcul |
|---|---|
| Forfait | Un montant fixe par période |
| Selon des critères | Des tranches selon la catégorie, la surface, les places, la zone…, avec des coefficients |
| À la diffusion | Diffusions comptées × montant par diffusion |
| Mixte | Un forfait minimum qui inclut un nombre de diffusions, puis un montant par diffusion au-delà |

Des **majorations et réductions** s'ajoutent (par exemple +25 % pour la musique live, −30 % pour un établissement saisonnier). Les taux s'additionnent.

**Une version de barème n'est jamais modifiée.** Pour changer les tarifs, cliquez sur **Nouvelle version** : elle commence le premier jour d'une période et clôt la précédente. Les avis déjà émis ne changent pas.

### Le simulateur

*Redevances › Simulateur* calcule ce que doit un lieu pour une période, avec le détail ligne par ligne. Vous pouvez modifier les hypothèses (surface, places, catégorie, diffusions, barème) pour préparer une discussion avec un exploitant ; **Revenir aux caractéristiques du lieu** annule ces changements. Le simulateur n'enregistre rien.

![Simulateur](images/guide/13-simulateur.png)

### Avis et paiements

*Redevances › Avis & paiements*.

![Avis et paiements](images/guide/10-avis.png)

Un avis passe par les statuts suivants : *À émettre* → *Émis* → *Payé partiellement* → *Payé*. Il passe *En retard* après l'échéance, ou *Annulé* sur décision motivée d'un administrateur.

1. **Générer** (administrateur) : choisissez le mois clos et cliquez sur **Aperçu**, puis sur **Générer**. Les avis du mois sont aussi générés automatiquement le 1er de chaque mois. Un avis à émettre peut être recalculé.
2. **Émettre** (administrateur) : l'avis reçoit un numéro définitif `LR-AAAA-NNNNN` et une échéance, 30 jours plus tard par défaut. Il n'est plus recalculé.
3. **PDF** : imprimez ou envoyez l'avis à l'exploitant.
4. **Enregistrer un paiement** (agent ou administrateur) : montant, date, moyen de paiement (espèces, mobile money ou virement), référence et commentaire. Un paiement ne peut pas dépasser le reste dû.

Après l'échéance, une **pénalité** de 2 % par mois entamé s'ajoute sur le reste dû, dans la limite de 20 % du montant de l'avis (valeurs par défaut). Elle est recalculée chaque nuit.

Pour annuler un avis, l'administrateur doit donner un motif et annuler d'abord ses paiements. Le numéro reste attribué. Un paiement déjà réparti ne peut plus être annulé.

### La répartition aux ayants droit

*Redevances › Répartitions* (administrateur).

![Répartitions](images/guide/11-repartitions.png)

1. Cliquez sur **Nouvelle répartition**, choisissez les dates d'encaissement (*Encaissés du … au …*), puis cliquez sur **Calculer**.
2. Vérifiez le brouillon : total encaissé, frais de gestion (15 % par défaut), montant net, détail *Par ayant droit* et *Détail ligne par ligne*.
3. **Recalculer** si des clés ou des paiements ont changé ; **Valider** quand tout est juste. Une répartition validée est définitive.
4. **Reversements CSV** télécharge la liste des montants à verser à chaque ayant droit.

Le net est partagé entre les avis selon ce que chacun a encaissé. La part d'un avis est ensuite partagée entre les œuvres **selon leurs diffusions dans ce lieu** pendant la période de l'avis, puis entre les ayants droit selon les clés.

- Si le lieu n'a aucune diffusion, on utilise les diffusions de tous les lieux (« pot commun »).
- Si les clés d'une œuvre sont incomplètes, sa part va au **compte d'attente**. Elle sera reversée à la répartition suivante, une fois les clés complétées.

### La synthèse

*Redevances › Synthèse* présente le montant dû, l'encaissé, le reste à payer et les retards, avec le taux de recouvrement par mois, par zone et par type d'établissement, ainsi que les sommes à reverser par ayant droit. **Avis (CSV)** et **Synthèse (PDF)** l'exportent.

![Synthèse des redevances](images/guide/09-redevances.png)

## 11. Administration

### Utilisateurs

*Administration › Utilisateurs* : cliquez sur **Nouvel utilisateur**, saisissez son nom et son e-mail, choisissez son rôle (*Agent* ou *Administrateur*) et définissez un mot de passe initial. Demandez-lui de le changer à sa première connexion, depuis le menu de son nom.

### Référentiels

*Administration › Référentiels* gère trois listes : **catégories de lieu**, **genres musicaux** et **langues**.

![Référentiels](images/guide/16-referentiels.png)

- **Nouvelle valeur** : saisissez un code court (définitif), un libellé, une description facultative et un ordre d'affichage.
- Le libellé, la description et l'ordre peuvent être modifiés à tout moment ; **le code, jamais**.
- Une valeur encore utilisée ne peut pas être supprimée. **Désactivez-la** : elle n'est plus proposée dans les formulaires mais reste affichée sur les fiches qui l'utilisent.

### Réglages

*Administration › Réglages* ajuste le système sans le redémarrer. **Valeurs par défaut** rétablit les valeurs d'origine.

| Réglage | Défaut | Effet |
|---|---|---|
| Score minimal | 15 | Exigence pour reconnaître un titre ; plus haut = moins d'erreurs, mais plus d'oublis |
| Marge sur le 2ᵉ candidat | 2,0 | Le titre reconnu doit nettement dépasser le suivant |
| Écart maximal | 45 s | Au-delà de ce silence, une nouvelle diffusion commence |
| Tolérance de durée | 30 s | Sert à détecter qu'un titre a été rejoué |
| Détections minimales | 2 | En dessous, une diffusion n'est pas comptée |
| Délai de paiement | 30 j | Échéance d'un avis après son émission |
| Pénalité mensuelle | 2 % | Par mois de retard entamé |
| Plafond des pénalités | 20 % | Du montant de l'avis |
| Frais de gestion | 15 % | Retenus avant répartition |
| Délai d'inactivité | 10 min | Délai après lequel un téléphone silencieux est signalé inactif |

> Modifiez les réglages de reconnaissance avec prudence, de préférence après une campagne de mesures dans de vrais lieux.

### Journal d'audit

*Administration › Journal d'audit* trace qui a créé, modifié ou supprimé quoi, et quand, avec l'ancienne et la nouvelle valeur. Il couvre les barèmes et leurs versions, les lieux, les œuvres, les ayants droit, les clés, les avis, les paiements, les répartitions, les réglages, les utilisateurs et les téléphones. Les mots de passe n'y figurent jamais.

## 12. Questions fréquentes

**Un titre joué dans un lieu n'apparaît pas.**
Vérifiez que l'œuvre est au catalogue avec le statut *Indexée*, que le téléphone du lieu est *En écoute* et qu'il est affecté au bon lieu. Une version live ou un remix très différent de l'enregistrement du catalogue peut ne pas être reconnu.

**Un téléphone est signalé inactif.**
Appelez l'exploitant : le téléphone est-il branché, allumé, l'appli ouverte ? Consultez son journal de surveillance dans *Appareils*. Si le téléphone a disparu, révoquez-le.

**La couverture d'un lieu est faible.**
Vérifiez les heures d'ouverture saisies et le réglage de batterie *Sans restriction* sur le téléphone. Vérifiez aussi qu'il n'a pas été débranché la nuit.

**Le téléphone enrôlé ne propose pas de changer de lieu.**
C'est voulu. Un administrateur change le lieu affecté dans *Appareils*.

**Un exploitant conteste son avis.**
Ouvrez la fiche du lieu : diffusions par jour, titres et heures de pointe. Le journal des diffusions filtré sur ce lieu et l'export CSV donnent le détail. Le simulateur montre le calcul ligne par ligne.

**Une œuvre reste au compte d'attente.**
Complétez ses clés de répartition à 100 %. Les sommes en attente seront reversées à la prochaine répartition.

**Je ne peux pas supprimer une catégorie, un lieu ou un avis.**
Ils sont déjà utilisés. Désactivez la catégorie ou le lieu ; annulez l'avis avec un motif.

## 13. Glossaire

| Terme | Définition |
|---|---|
| Avis de redevance | Document qui indique ce qu'un lieu doit pour une période, avec un numéro et une échéance |
| Ayant droit | Personne ou société qui touche une part des droits d'une œuvre (auteur, compositeur, interprète, éditeur, producteur) |
| Barème | Règle de calcul de la redevance d'un type d'établissement ; versionné |
| Clé de répartition | Part de chaque ayant droit dans une œuvre ; le total fait 100 % |
| Compte d'attente | Sommes qui ne peuvent pas encore être versées, faute de clés complètes |
| Couverture d'écoute | Part des heures d'ouverture d'un lieu réellement écoutée par un téléphone |
| Détection | Reconnaissance d'un titre dans une fenêtre d'écoute de 12 secondes |
| Diffusion | Passage complet d'un titre dans un lieu, formé de plusieurs détections successives |
| Empreinte acoustique | Résumé mathématique du son, calculé sur le téléphone ; il ne permet pas de réentendre la musique ni les conversations |
| Enrôlement | Mise en service d'un téléphone avec un code à usage unique, qui l'attache à un lieu |
| ISRC | Code international qui identifie un enregistrement ; « GA » désigne le Gabon |
| Répartition | Partage de l'argent encaissé entre les ayants droit, après frais de gestion |
| Révocation | Coupure immédiate des accès d'un téléphone |
