// Génère le scénario de test (recette fonctionnelle) LAB REC au format Word.
// Usage : node scenario-test.js <sortie.docx>
const fs = require('fs');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, Table, TableRow, TableCell, WidthType,
  ShadingType, BorderStyle, AlignmentType, LevelFormat, PageBreak, TableOfContents, Header, Footer,
  PageNumber, TabStopType, PageOrientation, VerticalAlign,
} = require('docx');

const sortie = process.argv[2];
const NUIT = '14213D', ORANGE = 'C85A0A', GRIS = '5B6577', FILET = 'C9D1DC', FOND_TETE = 'E9EEF5', FOND_DOMAINE = 'F3F5F8';
const POLICE = 'Calibri';
const LARGEUR = 15137; // A4 paysage 29,7 cm − 2 × 1,5 cm

// ------------------------------------------------------------------------------------------------
// Contenu
// ------------------------------------------------------------------------------------------------
// Chaque cas : [id, objectif, prérequis, étapes[], résultat attendu, priorité]
const DOMAINES = [
  {
    code: 'A', titre: 'Connexion, rôles et session',
    cas: [
      ['A01', 'Se connecter en administrateur', 'Compte administrateur', ['Ouvrir le backoffice.', 'Saisir l\'e-mail et le mot de passe administrateur.', 'Cliquer sur « Se connecter ».'], 'Le tableau de bord s\'affiche. Le menu comprend les six rubriques, dont Administration. Le nom et le rôle « Administrateur » apparaissent en haut à droite.', 'Haute'],
      ['A02', 'Refuser un mot de passe erroné', '—', ['Saisir un e-mail valide et un mauvais mot de passe.', 'Cliquer sur « Se connecter ».'], 'Un message d\'erreur s\'affiche. Aucune page n\'est accessible.', 'Haute'],
      ['A03', 'Restreindre l\'agent', 'Compte agent', ['Se connecter en agent.', 'Parcourir le menu.', 'Saisir directement l\'adresse …/utilisateurs puis …/reglages.'], 'Le groupe Administration n\'est pas proposé. Les adresses saisies ramènent au tableau de bord.', 'Haute'],
      ['A04', 'Se déconnecter', 'Session ouverte', ['Cliquer sur son nom, puis sur « Se déconnecter ».', 'Utiliser le bouton Précédent du navigateur.'], 'Retour à l\'écran de connexion. Aucune donnée n\'est affichée avec le bouton Précédent.', 'Moyenne'],
      ['A05', 'Changer son mot de passe', 'Session ouverte', ['Ouvrir le menu de son nom.', 'Saisir l\'ancien mot de passe, le nouveau et la confirmation.', 'Se déconnecter, puis se reconnecter avec le nouveau mot de passe.', 'Remettre l\'ancien mot de passe.'], 'Le changement est accepté. L\'ancien mot de passe ne fonctionne plus, le nouveau oui. Une confirmation différente est refusée.', 'Moyenne'],
      ['A06', 'Basculer le thème', 'Session ouverte', ['Cliquer sur le bouton soleil / lune.', 'Recharger la page.'], 'L\'interface passe en thème sombre, reste lisible (graphiques compris) et le thème est conservé après rechargement.', 'Basse'],
    ],
  },
  {
    code: 'B', titre: 'Catalogue, ayants droit et clés',
    cas: [
      ['B01', 'Ajouter une œuvre avec son audio', 'Un MP3 d\'au moins 1 min', ['Catalogue › « Nouvelle œuvre ».', 'Saisir titre, artiste, ISRC.', 'Déposer le MP3, puis « Enregistrer ».', 'Observer le statut.'], 'L\'œuvre apparaît. Le statut passe de « En attente » à « Indexation… » puis « Indexée » en moins d\'une minute.', 'Haute'],
      ['B02', 'Refuser un format non audio', '—', ['Créer une œuvre.', 'Déposer un fichier .txt ou .pdf.'], 'Le dépôt est refusé avec « Format non pris en charge » et la liste des formats acceptés. Au-delà de 60 Mo, « Fichier trop volumineux ».', 'Moyenne'],
      ['B03', 'Classer une œuvre', 'Référentiels genres et langues chargés', ['Modifier une œuvre dont l\'ISRC commence par GA.', 'Vérifier la suggestion d\'origine.', 'Choisir origine, genre et langue ; enregistrer.', 'Filtrer le catalogue par origine puis par genre.'], 'La suggestion « National » apparaît. Les badges s\'affichent dans le catalogue. Les filtres ne gardent que les œuvres correspondantes.', 'Haute'],
      ['B04', 'Rechercher une œuvre', 'Catalogue rempli', ['Saisir une partie d\'un titre dans « Titre… ».', 'Saisir une partie d\'un nom dans « Artiste… ».'], 'La liste se filtre au fil de la saisie.', 'Basse'],
      ['B05', 'Consulter la fiche d\'une œuvre', 'Œuvre déjà diffusée', ['Cliquer sur le titre d\'une œuvre.', 'Changer la période (7, 30, 90, 365 jours).', 'Cliquer sur un lieu de la carte « Lieux qui la diffusent le plus ».'], 'La fiche affiche chiffres clés, diffusions par jour, lieux, heures de diffusion, ayants droit, revenus répartis et dernières diffusions. Les chiffres suivent la période. Le lien ouvre la fiche du lieu.', 'Moyenne'],
      ['B06', 'Créer un ayant droit', '—', ['Catalogue › Ayants droit › « Nouvel ayant droit ».', 'Saisir nom, nature, code IPI, numéro mobile money.', 'Enregistrer.'], 'L\'ayant droit apparaît dans la liste et devient proposable dans les clés.', 'Moyenne'],
      ['B07', 'Contrôler les clés de répartition', 'Une œuvre et deux ayants droit', ['Catalogue › Clés de répartition, choisir l\'œuvre.', 'Ajouter deux lignes à 50 % et 30 %.', 'Tenter d\'enregistrer.', 'Cliquer sur « Compléter à 100 % », puis enregistrer.'], 'À 80 %, un avertissement s\'affiche et l\'enregistrement est impossible. Après complément, la dernière ligne vaut 50 % et l\'enregistrement réussit.', 'Haute'],
    ],
  },
  {
    code: 'C', titre: 'Référentiels',
    cas: [
      ['C01', 'Ajouter une valeur', 'Administrateur', ['Administration › Référentiels › onglet Genres musicaux.', '« Nouvelle valeur » : code, libellé, ordre.', 'Ouvrir le dialogue d\'une œuvre.'], 'La valeur est listée et proposée dans le champ Genre de l\'œuvre.', 'Moyenne'],
      ['C02', 'Protéger le code', 'Une valeur existante', ['Modifier une valeur.'], 'Le champ Code est en lecture seule. Libellé, description et ordre sont modifiables.', 'Moyenne'],
      ['C03', 'Refuser la suppression d\'une valeur utilisée', 'Catégorie B affectée à un lieu', ['Onglet Catégories de lieu.', 'Supprimer la catégorie B et confirmer.'], 'Refus avec le message « … sert encore à N fiche(s) : désactivez cette valeur plutôt ». Rien n\'est supprimé.', 'Haute'],
      ['C04', 'Désactiver une valeur', 'Une valeur utilisée', ['Désactiver la valeur.', 'Ouvrir une fiche qui l\'utilise, puis le formulaire d\'une nouvelle fiche.'], 'La fiche existante l\'affiche toujours. Le formulaire ne la propose plus. Elle n\'est plus proposée dans les barèmes « selon des critères ».', 'Moyenne'],
    ],
  },
  {
    code: 'D', titre: 'Lieux',
    cas: [
      ['D01', 'Créer un lieu complet', 'Administrateur ou agent', ['Terrain › Lieux › « Nouveau lieu ».', 'Renseigner identité, coordonnées, catégorie, surface, places.', 'Saisir les horaires du lundi, puis « Lundi sur tous les jours ».', 'Enregistrer, puis ouvrir le tableau de bord.'], 'Le lieu est créé avec les mêmes horaires tous les jours et apparaît sur la carte à sa position.', 'Haute'],
      ['D02', 'Consulter la fiche d\'un lieu', 'Lieu avec diffusions', ['Cliquer sur le nom du lieu.', 'Changer la période.', 'Cliquer sur « Journal », puis sur « Simuler la redevance ».'], 'La fiche affiche chiffres clés, graphiques, mini-carte, heures de pointe, redevance, téléphones, couverture et dernières diffusions. Les boutons ouvrent le journal et le simulateur filtrés sur ce lieu.', 'Moyenne'],
      ['D03', 'Interdire la suppression d\'un lieu facturé', 'Lieu ayant des avis', ['Supprimer le lieu.'], 'Suppression refusée avec un message invitant à le désactiver. La désactivation fonctionne.', 'Moyenne'],
      ['D04', 'Signaler les horaires manquants', 'Lieu sans horaires', ['Ouvrir Terrain › Couverture et la fiche du lieu.'], 'La couverture affiche « horaires non renseignés » au lieu d\'un pourcentage.', 'Basse'],
    ],
  },
  {
    code: 'E', titre: 'Téléphones : enrôlement, verrouillage, révocation',
    cas: [
      ['E01', 'Créer un code d\'enrôlement', 'Administrateur ; un lieu actif', ['Terrain › Appareils › « Enrôler un téléphone ».', 'Saisir un nom, choisir le lieu, validité 24 heures.', '« Créer le code ».'], 'Un code de 8 caractères s\'affiche avec un bouton de copie. Il est listé dans « Codes d\'enrôlement ».', 'Haute'],
      ['E02', 'Enrôler un téléphone', 'Code E01 ; appli installée', ['Sur le téléphone, onglet « Code d\'enrôlement ».', 'Saisir serveur et code, toucher « Enrôler ce téléphone ».', 'Accepter les autorisations.'], 'Le téléphone affiche le lieu choisi. Il n\'y a ni onglet Lieu ni bouton Changer, mais la mention « Affecté par l\'administrateur ». Le téléphone apparaît dans Appareils avec le badge « Jeton propre ».', 'Haute'],
      ['E03', 'Refuser la réutilisation d\'un code', 'Code déjà utilisé', ['Sur un 2e téléphone, saisir le même code.'], 'Enrôlement refusé avec un message explicite.', 'Haute'],
      ['E04', 'Refuser un code annulé', 'Code non utilisé', ['Annuler le code dans « Codes d\'enrôlement ».', 'Le saisir sur un téléphone.'], 'Enrôlement refusé.', 'Moyenne'],
      ['E05', 'Déplacer un téléphone enrôlé', 'Téléphone E02 en écoute', ['Dans Appareils, modifier le « Lieu affecté » du téléphone.', 'Attendre une minute.', 'Diffuser un titre du catalogue.'], 'Le téléphone affiche le nouveau lieu sans nouvel enrôlement. La nouvelle diffusion est rattachée au nouveau lieu.', 'Haute'],
      ['E06', 'Vérifier le verrouillage côté serveur', 'Téléphone enrôlé (test technique)', ['Rejouer une requête d\'écoute du téléphone en indiquant un autre lieu.', 'Demander la liste des lieux avec le jeton du téléphone.'], 'L\'écoute pour un autre lieu est refusée (403, message citant le lieu affecté). La liste ne contient que son lieu. Ce cas est aussi couvert par les tests automatisés.', 'Haute'],
      ['E07', 'Révoquer un téléphone', 'Téléphone E02', ['Dans Appareils, « Révoquer le jeton du téléphone », puis confirmer.', 'Observer le téléphone.'], 'Les envois sont refusés immédiatement. L\'appli affiche « Session expirée, reconnectez-vous ». Il faut un nouveau code pour la remettre en service.', 'Haute'],
      ['E08', 'Utiliser un compte agent sur le téléphone', 'Compte agent', ['Onglet « Compte agent » : e-mail et mot de passe.', 'Choisir un lieu par la recherche.', 'Toucher « Changer » et choisir un autre lieu.'], 'L\'agent voit tous les lieux actifs et peut changer de lieu quand l\'écoute est arrêtée.', 'Moyenne'],
    ],
  },
  {
    code: 'F', titre: 'Écoute et comptage des diffusions',
    cas: [
      ['F01', 'Compter un titre diffusé', 'Téléphone en écoute ; titre indexé', ['Diffuser un titre du catalogue en entier, à volume de salle.', 'Observer l\'écran Écoute.', 'Ouvrir le journal des diffusions.'], 'Le « Dernier titre reconnu » s\'affiche en moins d\'une minute. Le journal contient exactement une diffusion, au bon lieu et à la bonne heure (heure de Libreville).', 'Haute'],
      ['F02', 'Compter un titre rejoué', 'Idem F01', ['Diffuser deux fois de suite le même titre.'], 'Deux diffusions distinctes sont comptées.', 'Haute'],
      ['F03', 'Ignorer un titre hors catalogue', 'Un titre absent du catalogue', ['Diffuser ce titre en entier.', 'Consulter l\'onglet Historique.'], 'Aucune diffusion n\'est créée. L\'historique montre des fenêtres non reconnues.', 'Haute'],
      ['F04', 'Ignorer conversations et bruit', 'Téléphone en écoute', ['Laisser le téléphone 10 min dans une salle sans musique, avec des conversations.'], 'Aucune diffusion n\'est créée.', 'Haute'],
      ['F05', 'Ne pas compter deux fois avec deux téléphones', 'Deux téléphones dans le même lieu', ['Diffuser un titre du catalogue en entier.'], 'Une seule diffusion pour ce passage.', 'Haute'],
      ['F06', 'Compter hors ligne', 'Téléphone en écoute', ['Activer le mode avion.', 'Diffuser deux titres du catalogue.', 'Observer le compteur et « En attente d\'envoi ».', 'Désactiver le mode avion.'], 'Hors ligne, le compteur affiche les titres « Reconnu sur le téléphone (hors ligne) » et les envois s\'accumulent. Au retour du réseau, la file se vide et le journal contient deux diffusions aux heures réelles, sans doublon.', 'Haute'],
      ['F07', 'Écouter écran éteint', 'Batterie « Sans restriction »', ['Démarrer l\'écoute, éteindre l\'écran 30 min en diffusant de la musique.'], 'La notification permanente reste affichée. Les diffusions de cette période sont comptées.', 'Haute'],
      ['F08', 'Simuler un téléphone sans téléphone', 'Accès technique au serveur', ['Lancer le script de simulation de salle (voir README).'], 'Une diffusion par passage, deux pour le titre rejoué en fin de playlist.', 'Moyenne'],
    ],
  },
  {
    code: 'G', titre: 'Surveillance des téléphones et couverture',
    cas: [
      ['G01', 'Suivre un téléphone en écoute', 'Téléphone en écoute', ['Ouvrir Terrain › Appareils.'], 'État « En écoute », batterie, température, réseau, file d\'attente et dernier signal datant de moins de 2 minutes.', 'Haute'],
      ['G02', 'Alerter sur un téléphone muet', 'Délai d\'inactivité réglé à 2 min', ['Éteindre le téléphone en cours d\'écoute (sans arrêter l\'écoute).', 'Attendre 3 minutes, backoffice ouvert.'], 'Le téléphone passe « Inactif ». Un message s\'affiche, la cloche se met à jour et la couche Téléphones de la carte change de couleur. Remettre ensuite le délai à 10 min.', 'Haute'],
      ['G03', 'Ne pas alerter sur un arrêt volontaire', 'Téléphone en écoute', ['Arrêter l\'écoute depuis l\'appli.'], 'État « Écoute arrêtée », sans alerte.', 'Moyenne'],
      ['G04', 'Signaler un silence prolongé', 'Téléphone en écoute', ['Laisser le téléphone 16 min dans une pièce silencieuse.'], 'Le téléphone émet une notification d\'alerte. L\'événement figure dans l\'historique de surveillance du téléphone.', 'Moyenne'],
      ['G05', 'Mesurer la couverture', 'Lieu avec horaires et écoute', ['Ouvrir Terrain › Couverture sur 7 jours.'], 'Chaque lieu affiche minutes écoutées / minutes d\'ouverture. Les lieux sont classés du moins bien au mieux couvert.', 'Moyenne'],
    ],
  },
  {
    code: 'H', titre: 'Tableau de bord, journal et exports',
    cas: [
      ['H01', 'Filtrer le tableau de bord', 'Diffusions existantes', ['Choisir « 7 jours », puis un lieu.', 'Comparer le nombre de diffusions au journal filtré pareil, « Comptées seulement » coché.'], 'Les chiffres et graphiques se mettent à jour. Le total du tableau de bord égale le nombre de lignes du journal.', 'Haute'],
      ['H02', 'Utiliser la carte des lieux', 'Lieux géolocalisés', ['Changer de couche : Diffusions, Couverture, Impayés, Téléphones.', 'Cliquer sur un groupe, puis sur un lieu.', 'Passer en plein écran.'], 'Chaque couche change la taille ou la couleur des cercles et sa légende. Le groupe zoome. La fiche résumée s\'ouvre avec ses liens. Le plein écran fonctionne.', 'Moyenne'],
      ['H03', 'Lire le répertoire diffusé', 'Œuvres classées et non classées', ['Survoler la barre national / étranger.', 'Cliquer sur « Classer les œuvres ».'], 'Les parts font 100 %. Les œuvres non classées apparaissent en gris. Une info-bulle donne les valeurs. Le lien ouvre le catalogue.', 'Moyenne'],
      ['H04', 'Filtrer, trier et partager le journal', 'Diffusions existantes', ['Combiner lieu, genre et origine (« Plus de filtres »).', 'Trier par confiance.', 'Copier l\'adresse et l\'ouvrir dans un autre navigateur connecté.'], 'La liste respecte tous les filtres et le tri. L\'autre navigateur affiche la même liste. « Effacer les filtres » remet tout à zéro.', 'Haute'],
      ['H05', 'Exporter en CSV', 'Filtres H04 actifs', ['Cliquer sur « Export CSV » et ouvrir le fichier dans Excel.'], 'Le fichier respecte les filtres, ne contient que des diffusions comptées, affiche correctement les accents et contient les colonnes origine, genre et langue.', 'Haute'],
      ['H06', 'Produire le rapport PDF', 'Diffusions sur la période', ['Tableau de bord › « Rapport PDF ».'], 'Un PDF lisible reprend la période et les principaux classements.', 'Moyenne'],
    ],
  },
  {
    code: 'J', titre: 'Redevances',
    cas: [
      ['J01', 'Créer une version de barème', 'Administrateur', ['Redevances › Barèmes, choisir un barème, « Nouvelle version ».', 'Tenter une date au 15 du mois.', 'Choisir le 1er jour de la période suivante ; enregistrer.'], 'Une date en milieu de période est refusée. La nouvelle version est créée, la précédente est close la veille et les avis existants sont inchangés.', 'Haute'],
      ['J02', 'Refuser un chevauchement de barèmes', 'Deux barèmes actifs', ['Ajouter à un barème un type d\'établissement déjà couvert par un autre barème actif.'], 'Refus avec un message indiquant le conflit.', 'Moyenne'],
      ['J03', 'Simuler une redevance', 'Lieu au barème « selon des critères »', ['Redevances › Simulateur, choisir le lieu.', 'Activer « Musique live ».', 'Modifier la surface.', '« Revenir aux caractéristiques du lieu ».'], 'Le détail ligne par ligne et le total s\'affichent. Avec +25 %, total = base × 1,25, arrondi au franc. La surface change la tranche. Le retour rétablit les valeurs. Rien n\'est enregistré.', 'Haute'],
      ['J04', 'Générer les avis d\'un mois', 'Administrateur ; mois clos', ['Avis & paiements, choisir le mois clos.', '« Aperçu », puis « Générer ».'], 'L\'aperçu liste les avis qui seront créés, avec leur montant, sans rien enregistrer. Les avis sont créés au statut « À émettre ».', 'Haute'],
      ['J05', 'Émettre un avis et l\'imprimer', 'Avis à émettre', ['Émettre l\'avis.', 'Ouvrir le PDF.'], 'Numéro LR-AAAA-NNNNN, suivant le dernier émis, sans trou. Échéance = émission + 30 jours. Le PDF reprend lieu, période, détail et total.', 'Haute'],
      ['J06', 'Enregistrer des paiements', 'Avis émis (agent ou administrateur)', ['« Enregistrer un paiement » pour la moitié du montant (mobile money, référence).', 'Tenter un paiement supérieur au reste.', 'Payer le reste.'], 'Statut « Payé partiellement » avec le bon reste. Le paiement excédentaire est refusé. Statut final « Payé ».', 'Haute'],
      ['J07', 'Calculer les pénalités de retard', 'Avis émis échu (test technique : délai de paiement à 0 j, relance lancée)', ['Lancer le recalcul des retards.', 'Consulter l\'avis.'], 'Statut « En retard ». Pénalité = 2 % du principal restant par mois entamé, dans la limite de 20 % du montant de l\'avis.', 'Moyenne'],
      ['J08', 'Annuler un avis', 'Administrateur ; avis émis', ['Annuler un avis qui a un paiement.', 'Annuler le paiement, puis l\'avis, sans motif puis avec motif.'], 'Le premier refus exige d\'annuler les paiements. Le motif est obligatoire. L\'avis passe « Annulé », son numéro reste attribué.', 'Moyenne'],
      ['J09', 'Répartir aux ayants droit', 'Paiements non répartis ; une œuvre aux clés incomplètes', ['Répartitions › « Nouvelle répartition », dates, « Calculer ».', 'Contrôler le brouillon.', '« Valider », puis « Reversements CSV ».', 'Tenter d\'annuler un paiement réparti.'], 'Frais de gestion = 15 % de l\'encaissé. La somme des parts égale le net. La part de l\'œuvre incomplète va au compte d\'attente. Après validation, le CSV liste les montants par ayant droit et le paiement réparti ne peut plus être annulé.', 'Haute'],
      ['J10', 'Reprendre le compte d\'attente', 'J09 validée', ['Compléter les clés de l\'œuvre à 100 %.', 'Créer une nouvelle répartition.'], 'Les sommes en attente de cette œuvre sont reprises et versées à ses ayants droit.', 'Haute'],
      ['J11', 'Contrôler la synthèse', 'Avis et paiements existants', ['Redevances › Synthèse.', 'Exporter « Avis (CSV) » et « Synthèse (PDF) ».'], 'Dû, encaissé, reste et retards concordent avec la liste des avis. Les exports reprennent les mêmes montants.', 'Moyenne'],
      ['J12', 'Restreindre les droits de l\'agent', 'Compte agent', ['Ouvrir Avis, Barèmes et Répartitions en agent.'], 'L\'agent peut consulter, simuler et enregistrer un paiement. Il ne peut ni générer, émettre ou annuler un avis, ni créer un barème ou une répartition.', 'Haute'],
      ['J13', 'Afficher la redevance sur le téléphone', 'Téléphone affecté à un lieu facturé', ['Ouvrir l\'écran Écoute, carte « Redevance du lieu ».'], 'Estimation de la période, dernier avis et total impayé identiques au backoffice.', 'Moyenne'],
    ],
  },
  {
    code: 'K', titre: 'Administration',
    cas: [
      ['K01', 'Créer un utilisateur', 'Administrateur', ['Administration › Utilisateurs › « Nouvel utilisateur », rôle Agent.', 'Se connecter avec ce compte.'], 'Connexion réussie avec les droits d\'un agent (cas A03).', 'Haute'],
      ['K02', 'Modifier un réglage', 'Administrateur', ['Réglages : saisir un délai d\'inactivité de 1 min.', 'Saisir 15 min et enregistrer.', '« Valeurs par défaut ».'], 'La valeur 1 est refusée (minimum 2). La valeur 15 est appliquée sans redémarrage. Le bouton rétablit 10 min.', 'Moyenne'],
      ['K03', 'Tracer les modifications', 'Administrateur', ['Modifier la surface d\'un lieu.', 'Ouvrir le journal d\'audit.'], 'Une ligne indique l\'auteur, la date, le lieu, l\'ancienne et la nouvelle valeur. Un changement de mot de passe n\'affiche jamais le mot de passe.', 'Haute'],
      ['K04', 'Recevoir les notifications', 'Avis en retard, clés incomplètes', ['Ouvrir la cloche.', 'Activer les notifications du navigateur.'], 'La cloche liste les avis en retard et, pour l\'administrateur, les avis à émettre, la répartition à valider et les œuvres aux clés incomplètes.', 'Moyenne'],
    ],
  },
  {
    code: 'L', titre: 'Sécurité et confidentialité',
    cas: [
      ['L01', 'Refuser l\'API sans jeton', 'Test technique', ['Appeler /api/lieux sans en-tête d\'autorisation.'], 'Réponse 401.', 'Haute'],
      ['L02', 'Refuser l\'API admin à un agent', 'Test technique ; jeton agent', ['Appeler /api/utilisateurs avec le jeton agent.'], 'Réponse 403.', 'Haute'],
      ['L03', 'Vérifier qu\'aucun son ne quitte le téléphone', 'Test technique ; proxy ou journal du serveur', ['Observer une requête d\'écoute envoyée par le téléphone.'], 'La requête ne contient que des empreintes numériques et des métadonnées (téléphone, lieu, heure). Elle ne contient aucun fichier ni flux audio.', 'Haute'],
      ['L04', 'Vérifier la configuration de production', 'Avant mise en service', ['Contrôler HTTPS, secrets changés, mots de passe initiaux changés, APK signé.'], 'Tous les points du chapitre « Limites du prototype » du README sont traités.', 'Haute'],
    ],
  },
];

const PARCOURS = [
  ['Administrateur', 'Ajoute trois œuvres avec leur audio, les classe et complète leurs clés.', 'Œuvres « Indexée », clés à 100 %'],
  ['Administrateur', 'Crée un lieu de test avec coordonnées, catégorie et horaires.', 'Lieu visible sur la carte'],
  ['Administrateur', 'Crée un code d\'enrôlement pour ce lieu.', 'Code de 8 caractères'],
  ['Installateur', 'Enrôle le téléphone, règle la batterie sur « Sans restriction » et démarre l\'écoute.', 'Téléphone « En écoute » dans Appareils'],
  ['Exploitant', 'Diffuse pendant une heure une playlist contenant les trois œuvres (une deux fois) et un titre hors catalogue.', 'Quatre diffusions comptées, aucune pour le titre hors catalogue'],
  ['Agent', 'Vérifie le journal, la fiche du lieu et la couverture ; exporte le CSV.', 'Données cohérentes entre les écrans'],
  ['Administrateur', 'Coupe le réseau du téléphone 15 min pendant la diffusion, puis le rétablit.', 'Diffusions rattrapées, sans doublon'],
  ['Administrateur', 'Génère et émet l\'avis du lieu pour le mois clos (ou simule la période en cours).', 'Avis numéroté, PDF conforme au simulateur'],
  ['Agent', 'Enregistre le paiement de l\'exploitant.', 'Avis « Payé »'],
  ['Administrateur', 'Calcule puis valide la répartition des encaissements.', 'Parts des trois œuvres proportionnelles à leurs diffusions dans le lieu'],
  ['Administrateur', 'Exporte les reversements et contrôle la fiche de chaque œuvre (revenus répartis).', 'Montants identiques entre CSV et fiches'],
  ['Administrateur', 'Révoque le téléphone et supprime le lieu de test (ou le désactive s\'il a des avis).', 'Téléphone refusé, lieu retiré des listes'],
];

// ------------------------------------------------------------------------------------------------
// Mise en forme
// ------------------------------------------------------------------------------------------------
const bord = { style: BorderStyle.SINGLE, size: 4, color: FILET };
const bords = { top: bord, bottom: bord, left: bord, right: bord };

const p = (texte, o = {}) => new Paragraph({ spacing: { after: o.after ?? 120, before: o.before ?? 0 }, alignment: o.align, keepNext: o.keepNext, children: Array.isArray(texte) ? texte : [new TextRun({ text: texte, ...o.run })] });
const h1 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(t)] });
const h2 = (t) => new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(t)] });
const puce = (t) => new Paragraph({ numbering: { reference: 'puces', level: 0 }, spacing: { after: 60 }, children: Array.isArray(t) ? t : [new TextRun(t)] });

function cellule(contenu, largeur, o = {}) {
  const paras = (Array.isArray(contenu) ? contenu : [contenu]).map((c) => (c instanceof Paragraph ? c : new Paragraph({
    spacing: { before: 0, after: 40 }, alignment: o.align,
    children: [new TextRun({ text: c, size: o.size ?? 19, bold: o.bold, color: o.color })],
  })));
  return new TableCell({
    width: { size: largeur, type: WidthType.DXA }, borders: bords,
    shading: o.fond ? { fill: o.fond, type: ShadingType.CLEAR, color: 'auto' } : undefined,
    margins: { top: 60, bottom: 60, left: 90, right: 90 },
    verticalAlign: o.vAlign, columnSpan: o.span,
    children: paras,
  });
}

function tableauSimple(entetes, lignes, largeurs) {
  return new Table({
    width: { size: largeurs.reduce((a, b) => a + b, 0), type: WidthType.DXA }, columnWidths: largeurs,
    rows: [
      new TableRow({ tableHeader: true, cantSplit: true, children: entetes.map((e, j) => cellule(e, largeurs[j], { bold: true, color: NUIT, fond: FOND_TETE })) }),
      ...lignes.map((l) => new TableRow({ cantSplit: true, children: l.map((c, j) => cellule(c, largeurs[j])) })),
    ],
  });
}

const COLS = [850, 2150, 1850, 4250, 3550, 1100, 1387];
const ENTETES = ['ID', 'Objectif', 'Prérequis', 'Étapes', 'Résultat attendu', 'Statut', 'Remarques'];

function tableauDomaine(d) {
  const rows = [new TableRow({ tableHeader: true, cantSplit: true, children: ENTETES.map((e, j) => cellule(e, COLS[j], { bold: true, color: NUIT, fond: FOND_TETE })) })];
  for (const [id, objectif, prerequis, etapes, attendu, prio] of d.cas) {
    rows.push(new TableRow({
      cantSplit: true,
      children: [
        cellule([new Paragraph({ spacing: { after: 20 }, children: [new TextRun({ text: 'CT-' + id, bold: true, size: 19, color: NUIT })] }),
          new Paragraph({ children: [new TextRun({ text: prio, size: 16, color: prio === 'Haute' ? ORANGE : GRIS })] })], COLS[0]),
        cellule(objectif, COLS[1], { bold: true }),
        cellule(prerequis, COLS[2], { color: GRIS }),
        cellule(etapes.map((e, k) => `${k + 1}. ${e}`), COLS[3]),
        cellule(attendu, COLS[4]),
        cellule(['☐ OK', '☐ KO', '☐ Non testé'], COLS[5], { size: 18 }),
        cellule('', COLS[6]),
      ],
    }));
  }
  return new Table({ width: { size: LARGEUR, type: WidthType.DXA }, columnWidths: COLS, rows });
}

const totalCas = DOMAINES.reduce((n, d) => n + d.cas.length, 0);
const hautes = DOMAINES.reduce((n, d) => n + d.cas.filter((c) => c[5] === 'Haute').length, 0);

const contenu = [
  // Page de garde
  p([new TextRun({ text: 'LAB REC', bold: true, size: 30, color: ORANGE, characterSpacing: 40 })], { before: 2000, after: 0 }),
  p([new TextRun({ text: 'Scénario de test', bold: true, size: 64, color: NUIT })], { before: 120, after: 120 }),
  p([new TextRun({ text: 'Recette fonctionnelle du prototype : backoffice, appli Android et module redevances', size: 28, color: GRIS })], { after: 600 }),
  tableauSimple(['Élément', 'Valeur'], [
    ['Version testée', 'Prototype LAB REC — décembre 2026'],
    ['Nombre de cas', `${totalCas} cas répartis en ${DOMAINES.length} domaines, dont ${hautes} de priorité haute, et un parcours de bout en bout`],
    ['Environnement', '………………………………………………'],
    ['Testeur(s)', '………………………………………………'],
    ['Dates de la campagne', 'du ……/……/………… au ……/……/…………'],
  ], [3500, 8500]),
  new Paragraph({ children: [new PageBreak()] }),
  p([new TextRun({ text: 'Sommaire', bold: true, size: 36, color: NUIT })], { after: 200 }),
  new TableOfContents('Sommaire', { hyperlink: true, headingStyleRange: '1-2' }),
  new Paragraph({ children: [new PageBreak()] }),

  h1('1. Objet et périmètre'),
  p('Ce document décrit les tests à dérouler pour valider le prototype LAB REC avant un pilote en conditions réelles. Il couvre :'),
  puce('le backoffice : connexion et rôles, catalogue, référentiels, lieux, téléphones, tableau de bord, journal, exports, administration ;'),
  puce('l\'appli Android : enrôlement, écoute, comptage hors ligne, alertes, redevance du lieu ;'),
  puce('le module redevances : barèmes, simulateur, avis, paiements, pénalités, répartition aux ayants droit ;'),
  puce('la sécurité et la confidentialité : contrôle des accès, absence de son transmis.'),
  p('Les cas marqués « test technique » demandent un accès au serveur ou un outil d\'appel d\'API. Ils sont aussi couverts par la suite de tests automatisés du serveur (68 tests, 621 vérifications, tous réussis au 13/12/2026).', { before: 120 }),

  h1('2. Environnement et prérequis'),
  tableauSimple(['Élément', 'Prérequis'], [
    ['Serveur', 'Plateforme LAB REC démarrée ; adresse du backoffice et de l\'API joignables depuis le téléphone (même réseau ou serveur déployé)'],
    ['Comptes', 'Un compte administrateur et un compte agent (comptes de démonstration du README, à changer avant toute mise en production)'],
    ['Navigateurs', 'Chrome ou Edge récent ; un second navigateur pour le cas H04'],
    ['Téléphones', 'Deux téléphones Android 8 ou plus, avec l\'appli LAB REC installée, chargeurs, réseau Wi-Fi ou données'],
    ['Audio', 'Au moins trois titres du catalogue (fichiers MP3), un titre absent du catalogue, une enceinte'],
    ['Données', 'Données de démonstration chargées (lieux, œuvres, barèmes, avis) ; au moins un mois clos sans avis émis pour J04'],
    ['Réglages', 'Valeurs par défaut au début de la campagne ; noter et rétablir toute valeur modifiée pour un test'],
  ], [3000, 12137]),

  h1('3. Conventions'),
  tableauSimple(['Terme', 'Signification'], [
    ['Priorité haute', 'Fonction indispensable au pilote : un échec bloque la mise en service'],
    ['Priorité moyenne', 'Fonction importante : un contournement est acceptable pendant le pilote'],
    ['Priorité basse', 'Confort d\'utilisation'],
    ['OK', 'Le résultat obtenu correspond entièrement au résultat attendu'],
    ['KO', 'Écart constaté : remplir une fiche d\'anomalie (partie 7) et noter son numéro dans « Remarques »'],
    ['Non testé', 'Cas non déroulé : en indiquer la raison dans « Remarques »'],
  ], [3000, 12137]),
  p('Gravité d\'une anomalie : bloquante (empêche le test ou fausse un comptage ou un montant), majeure (fonction dégradée, contournement possible), mineure (présentation, libellé).', { before: 160 }),

  h1('4. Synthèse des cas'),
  tableauSimple(['Domaine', 'Cas', 'Priorité haute', 'OK', 'KO', 'Non testés'],
    DOMAINES.map((d) => [`${d.code}. ${d.titre}`, String(d.cas.length), String(d.cas.filter((c) => c[5] === 'Haute').length), '', '', ''])
      .concat([['Total', String(totalCas), String(hautes), '', '', '']]),
    [7137, 1600, 1900, 1500, 1500, 1500]),

  h1('5. Cas de test'),
];

for (const d of DOMAINES) {
  contenu.push(h2(`${d.code}. ${d.titre}`));
  contenu.push(tableauDomaine(d));
  contenu.push(p('', { after: 80 }));
}

contenu.push(
  h1('6. Parcours de bout en bout'),
  p('Ce parcours enchaîne les fonctions sur un lieu de test, de l\'ajout des œuvres jusqu\'au reversement aux ayants droit. Il se déroule sur une demi-journée, plus la période facturée.'),
  new Table({
    width: { size: LARGEUR, type: WidthType.DXA }, columnWidths: [700, 2000, 6400, 4000, 2037],
    rows: [
      new TableRow({ tableHeader: true, cantSplit: true, children: ['N°', 'Acteur', 'Action', 'Résultat attendu', 'Statut'].map((e, j) => cellule(e, [700, 2000, 6400, 4000, 2037][j], { bold: true, color: NUIT, fond: FOND_TETE })) }),
      ...PARCOURS.map(([acteur, action, attendu], k) => new TableRow({ cantSplit: true, children: [
        cellule(String(k + 1), 700, { bold: true, color: NUIT }), cellule(acteur, 2000), cellule(action, 6400), cellule(attendu, 4000), cellule('☐ OK   ☐ KO', 2037, { size: 18 }),
      ] })),
    ],
  }),

  new Paragraph({ children: [new PageBreak()] }),
  h1('7. Fiche d\'anomalie'),
  p('Remplir une fiche par écart constaté. Joindre une capture d\'écran ou l\'export concerné.'),
  tableauSimple(['Rubrique', 'À compléter'], [
    ['N° d\'anomalie', ''], ['Cas de test', 'CT-'], ['Date et heure', ''], ['Testeur', ''],
    ['Gravité', '☐ Bloquante     ☐ Majeure     ☐ Mineure'],
    ['Écran ou fonction', ''], ['Étapes pour reproduire', ['', '', '']], ['Résultat obtenu', ['', '', '']], ['Résultat attendu', ''],
    ['Pièces jointes', ''], ['Correction (date, version)', ''], ['Vérification après correction', '☐ Corrigée     ☐ Non corrigée'],
  ].map(([a, b]) => [a, b]), [4000, 11137]),

  new Paragraph({ children: [new PageBreak()] }),
  h1('8. Procès-verbal de recette'),
  p('Résultat de la campagne :'),
  tableauSimple(['Indicateur', 'Valeur'], [
    ['Cas déroulés', `…… / ${totalCas}`],
    ['Cas OK', '……'],
    ['Anomalies bloquantes ouvertes', '……'],
    ['Anomalies majeures ouvertes', '……'],
    ['Anomalies mineures ouvertes', '……'],
  ], [7000, 8137]),
  p('Décision :', { before: 240 }),
  p('☐ Recette prononcée sans réserve'),
  p('☐ Recette prononcée avec réserves (liste des anomalies à corriger avant le pilote jointe)'),
  p('☐ Recette refusée'),
  p('', { after: 240 }),
  new Table({
    width: { size: LARGEUR, type: WidthType.DXA }, columnWidths: [5045, 5046, 5046],
    rows: [
      new TableRow({ children: ['Pour l\'équipe projet', 'Pour le BUGADA', 'Pour le ministère de la Culture'].map((t) => cellule(t, 5045, { bold: true, color: NUIT, fond: FOND_TETE })) }),
      new TableRow({ height: { value: 1800, rule: 'atLeast' }, children: [0, 1, 2].map(() => cellule(['Nom :', 'Date :', 'Signature :'], 5045, { color: GRIS })) }),
    ],
  }),
);

const doc = new Document({
  creator: 'LAB REC', title: 'Scénario de test LAB REC', description: 'Recette fonctionnelle du prototype',
  features: { updateFields: true },
  styles: {
    default: { document: { run: { font: POLICE, size: 21 }, paragraph: { spacing: { line: 264 } } } },
    paragraphStyles: [
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: POLICE, size: 32, bold: true, color: NUIT },
        paragraph: { spacing: { before: 360, after: 160 }, keepNext: true, keepLines: true, outlineLevel: 0 } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: POLICE, size: 25, bold: true, color: ORANGE },
        paragraph: { spacing: { before: 280, after: 120 }, keepNext: true, keepLines: true, outlineLevel: 1 } },
    ],
  },
  numbering: { config: [{ reference: 'puces', levels: [{ level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 540, hanging: 270 } } } }] }] },
  sections: [{
    properties: {
      page: { size: { width: 11906, height: 16838, orientation: PageOrientation.LANDSCAPE }, margin: { top: 850, bottom: 850, left: 850, right: 850 } },
      titlePage: true,
    },
    headers: {
      default: new Header({ children: [new Paragraph({ tabStops: [{ type: TabStopType.RIGHT, position: LARGEUR }], children: [new TextRun({ text: 'LAB REC', bold: true, size: 18, color: ORANGE }), new TextRun({ text: '\tScénario de test — recette fonctionnelle', size: 18, color: GRIS })] })] }),
      first: new Header({ children: [new Paragraph({ children: [] })] }),
    },
    footers: {
      default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.RIGHT, children: [new TextRun({ children: ['Page ', PageNumber.CURRENT, ' sur ', PageNumber.TOTAL_PAGES], size: 18, color: GRIS })] })] }),
      first: new Footer({ children: [new Paragraph({ children: [] })] }),
    },
    children: contenu,
  }],
});

Packer.toBuffer(doc).then((b) => { fs.writeFileSync(sortie, b); console.log('écrit', sortie, Math.round(b.length / 1024), 'Ko ;', totalCas, 'cas'); });
