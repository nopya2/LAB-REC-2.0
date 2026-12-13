// Présentation LAB REC au Ministère de la Culture et au BUGADA — version compacte (13 diapositives),
// avec le format de facturation des lieux et le modèle économique retenus.
// Usage : NODE_PATH=node_modules node presentation2.js <sortie.pptx> <dossier images guide> <dossier images présentation>
const fs = require('fs');
const path = require('path');
const pptxgen = require('pptxgenjs');
const React = require('react');
const ReactDOMServer = require('react-dom/server');
const sharp = require('sharp');
const tb = require('react-icons/tb');
const { applyTheme } = require('C:/Users/user/.claude/skills/synced/f3e3fe7d-7cbe-444f-acb2-4138df9a431a_d58f06c5-b618-431d-9624-31a7aafc4d6c/pptx/scripts/apply_theme.js');

const [sortie, imgGuide, imgPres] = process.argv.slice(2);

const THEME = {
  name: 'LAB REC',
  headFontFace: 'Cambria',
  bodyFontFace: 'Calibri',
  colors: {
    dk1: '14213D', lt1: 'FFFFFF', dk2: '2B3A55', lt2: 'F1F3F7',
    accent1: 'E8731A', accent2: '1F5FAE', accent3: '2E7D4F', accent4: 'F2B33D', accent5: '6B7A90', accent6: 'C9D3E0',
    hlink: '1F5FAE', folHlink: '6B7A90',
  },
};

const pres = new pptxgen();
pres.layout = 'LAYOUT_16x9'; // 10 × 5,625 pouces
pres.title = 'LAB REC — Chaque diffusion compte';
pres.subject = 'Présentation au Ministère de la Culture et au BUGADA';
pres.author = 'Équipe LAB REC';
pres.company = 'LAB REC';
pres.theme = { headFontFace: THEME.headFontFace, bodyFontFace: THEME.bodyFontFace };
const C = pres.SchemeColor;

// --- Outils de composition ------------------------------------------------------------------------
const cacheIcones = {};
async function icone(nom, couleur = '#FFFFFF') {
  const cle = nom + couleur;
  if (!cacheIcones[cle]) {
    const svg = ReactDOMServer.renderToStaticMarkup(React.createElement(tb[nom], { color: couleur, size: 256 }));
    const png = await sharp(Buffer.from(svg)).resize(256, 256).png().toBuffer();
    cacheIcones[cle] = 'image/png;base64,' + png.toString('base64');
  }
  return cacheIcones[cle];
}

async function pastille(slide, nom, x, y, d, fond = C.accent1, nomObjet = 'Pastille') {
  slide.addShape(pres.shapes.OVAL, { x, y, w: d, h: d, fill: { color: fond }, line: { type: 'none' }, objectName: nomObjet });
  const t = d * 0.56;
  slide.addImage({ data: await icone(nom), x: x + (d - t) / 2, y: y + (d - t) / 2, w: t, h: t, altText: '', objectName: nomObjet + ' icône' });
}

function egaliseur(slide, x, yBas, hauteurs, couleur = C.accent1, largeur = 0.16, pas = 0.26) {
  hauteurs.forEach((h, k) => slide.addShape(pres.shapes.ROUNDED_RECTANGLE, {
    x: x + k * pas, y: yBas - h, w: largeur, h, rectRadius: largeur / 2, fill: { color: couleur }, line: { type: 'none' }, objectName: 'Égaliseur ' + (k + 1),
  }));
}

function carte(slide, x, y, w, h, nom, fond = C.background2) {
  slide.addShape(pres.shapes.ROUNDED_RECTANGLE, { x, y, w, h, rectRadius: 0.08, fill: { color: fond }, line: { type: 'none' }, objectName: nom });
}

function texte(slide, contenu, o) {
  slide.addText(contenu, { isTextBox: true, margin: 0, valign: 'top', color: C.text1, fontSize: 14, ...o });
}

function tailleImage(fichier, largeur) {
  const b = fs.readFileSync(fichier);
  return { w: largeur, h: (b.readUInt32BE(20) / b.readUInt32BE(16)) * largeur };
}

function capture(slide, fichier, x, y, largeur, alt, nom) {
  const t = tailleImage(fichier, largeur);
  slide.addShape(pres.shapes.RECTANGLE, { x: x - 0.05, y: y - 0.05, w: t.w + 0.1, h: t.h + 0.1, fill: { color: C.background2 }, line: { type: 'none' }, shadow: { type: 'outer', color: '14213D', opacity: 0.18, blur: 6, offset: 2, angle: 90 }, objectName: 'Cadre ' + nom });
  slide.addImage({ path: fichier, x, y, ...t, altText: alt, objectName: nom });
  return t;
}

// --- Dispositions -----------------------------------------------------------------------------------
pres.defineSlideMaster({
  title: 'TITRE', background: { color: C.text1 },
  objects: [
    { placeholder: { options: { align: 'left', name: 'title', type: 'title', x: 0.6, y: 0.95, w: 6.3, h: 1.45, fontSize: 40, bold: true, color: C.background1, valign: 'top', margin: 0 }, text: '' } },
    { placeholder: { options: { align: 'left', name: 'body', type: 'body', x: 0.6, y: 2.65, w: 5.8, h: 1.2, fontSize: 18, color: C.accent6, valign: 'top', margin: 0 }, text: '' } },
    { placeholder: { options: { align: 'left', name: 'date', type: 'body', x: 0.6, y: 4.55, w: 6.0, h: 0.4, fontSize: 12, color: C.accent6, valign: 'top', margin: 0 }, text: '' } },
  ],
});
pres.defineSlideMaster({
  title: 'CONTENU', background: { color: C.background1 },
  objects: [
    { placeholder: { options: { align: 'left', name: 'title', type: 'title', x: 0.5, y: 0.32, w: 9.0, h: 0.6, fontSize: 28, bold: true, color: C.text1, margin: 0, valign: 'top' }, text: '' } },
    { text: { text: 'LAB REC · Ministère de la Culture et BUGADA', options: { x: 0.5, y: 5.2, w: 5, h: 0.25, fontSize: 9, color: C.accent5, margin: 0 } } },
  ],
  slideNumber: { x: 9.0, y: 5.2, w: 0.5, h: 0.25, fontSize: 9, color: C.accent5, align: 'right' },
});
pres.defineSlideMaster({
  title: 'FIN', background: { color: C.text1 },
  objects: [
    { placeholder: { options: { align: 'left', name: 'title', type: 'title', x: 0.6, y: 1.2, w: 6.3, h: 1.55, fontSize: 44, bold: true, color: C.background1, margin: 0, valign: 'top' }, text: '' } },
    { placeholder: { options: { align: 'left', name: 'body', type: 'body', x: 0.6, y: 3.0, w: 6.0, h: 0.9, fontSize: 18, color: C.accent6, margin: 0, valign: 'top' }, text: '' } },
  ],
});

(async () => {
  let s;

  // ================================================================================================
  // 1. Titre
  pres.addSection({ title: 'Le projet' });
  s = pres.addSlide({ masterName: 'TITRE', sectionTitle: 'Le projet' });
  s.addText('Chaque diffusion compte', { placeholder: 'title' });
  s.addText('LAB REC mesure la musique diffusée dans les lieux publics pour rémunérer justement les créateurs gabonais', { placeholder: 'body' });
  s.addText('Présentation au Ministère de la Culture et au BUGADA · décembre 2026', { placeholder: 'date' });
  egaliseur(s, 7.2, 4.1, [0.9, 1.6, 2.4, 1.3, 2.9, 2.0, 1.1, 1.8, 0.7]);
  s.addNotes('Bonjour. LAB REC compte les diffusions musicales dans les bars, maquis, restaurants et boîtes de nuit, pour que la redevance de droit d\'auteur soit répartie selon ce qui est réellement joué. Je présente le principe, l\'impact culturel et social, le modèle économique retenu, puis une proposition de pilote.');

  // 2. Pourquoi LAB REC (enjeux + réponse)
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Le projet' });
  s.addText('Pourquoi LAB REC', { placeholder: 'title' });
  texte(s, 'Les enjeux', { x: 0.5, y: 1.1, w: 4.8, h: 0.35, fontSize: 16, bold: true, color: C.accent1 });
  const enjeux = [
    ['TbScale', 'Répartir équitablement suppose de savoir ce qui est joué. Sans relevé, on s\'appuie sur des estimations.'],
    ['TbBuildingStore', 'La musique diffusée dans les bars, maquis et boîtes de nuit reste invisible dans les données.'],
    ['TbReceipt', 'Les exploitants attendent des montants justifiés et lisibles.'],
    ['TbFlag', 'La politique culturelle manque d\'indicateurs sur le répertoire national diffusé.'],
  ];
  for (let k = 0; k < 4; k++) {
    const y = 1.55 + k * 0.85;
    await pastille(s, enjeux[k][0], 0.5, y, 0.52);
    texte(s, enjeux[k][1], { x: 1.2, y: y - 0.06, w: 4.2, h: 0.68, fontSize: 13, valign: 'middle' });
  }
  carte(s, 5.75, 1.1, 3.75, 3.85, 'Encadré réponse', C.text1);
  texte(s, 'Notre réponse', { x: 6.05, y: 1.3, w: 3.2, h: 0.35, fontSize: 16, bold: true, color: C.accent1 });
  const reponse = [
    ['TbEar', 'Mesurer', 'chaque passage, grâce à un téléphone posé dans le lieu'],
    ['TbCoins', 'Rémunérer', 'les œuvres réellement jouées, lieu par lieu'],
    ['TbChartBar', 'Éclairer', 'la politique culturelle par des indicateurs fiables'],
  ];
  for (let k = 0; k < 3; k++) {
    const y = 1.8 + k * 0.82;
    await pastille(s, reponse[k][0], 6.05, y, 0.5);
    texte(s, [{ text: reponse[k][1], options: { bold: true, breakLine: true, fontSize: 15 } }, { text: reponse[k][2] }], { x: 6.7, y: y - 0.04, w: 2.6, h: 0.72, fontSize: 12, color: C.background1 });
  }
  texte(s, 'Le prototype fonctionne : nous proposons un pilote.', { x: 6.05, y: 4.35, w: 3.2, h: 0.45, fontSize: 13, italic: true, color: C.accent6 });
  s.addNotes('Ces enjeux sont communs aux sociétés de gestion collective qui collectent dans les lieux sonorisés. Le relevé exhaustif des diffusions était hors de portée ; il devient possible avec un simple téléphone. Notre réponse tient en trois verbes : mesurer, rémunérer, éclairer.');

  // 3. Comment ça marche, sans rien enregistrer
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Le projet' });
  s.addText('Comment ça marche, sans rien enregistrer', { placeholder: 'title' });
  const etapes = [
    ['TbDeviceMobile', '1. Écouter', 'Un téléphone posé dans le lieu calcule l\'empreinte acoustique de la musique toutes les 6 secondes.'],
    ['TbFingerprint', '2. Reconnaître', 'Le serveur la compare au catalogue et compte une diffusion par passage complet.'],
    ['TbReportMoney', '3. Facturer et répartir', 'Barèmes, avis, paiements, puis répartition aux ayants droit.'],
  ];
  for (let k = 0; k < 3; k++) {
    const x = 0.5 + k * 3.07;
    carte(s, x, 1.1, 2.86, 2.1, 'Étape ' + (k + 1));
    await pastille(s, etapes[k][0], x + 0.25, 1.3, 0.55, k === 2 ? C.accent2 : C.accent1);
    texte(s, etapes[k][1], { x: x + 0.95, y: 1.38, w: 1.8, h: 0.4, fontSize: 16, bold: true, fontFace: 'Cambria', valign: 'middle' });
    texte(s, etapes[k][2], { x: x + 0.25, y: 2.05, w: 2.4, h: 1.05, fontSize: 13, color: C.text2 });
    if (k < 2) s.addShape(pres.shapes.ISOSCELES_TRIANGLE, { x: x + 2.89, y: 2.07, w: 0.2, h: 0.16, rotate: 90, fill: { color: C.accent6 }, line: { type: 'none' }, objectName: 'Flèche ' + (k + 1) });
  }
  carte(s, 0.5, 3.45, 9.0, 1.5, 'Bandeau confiance', C.text1);
  const confiance = [
    ['TbMicrophoneOff', 'Aucun son enregistré', 'Seules des empreintes partent, impossibles à réécouter.'],
    ['TbWifiOff', 'Hors ligne', 'Le téléphone compte et envoie au retour du réseau.'],
    ['TbLock', 'Verrouillé', 'Attaché à son lieu, désactivable à distance.'],
    ['TbServer', 'Souverain', 'Journal d\'audit ; hébergement possible au Gabon.'],
  ];
  for (let k = 0; k < 4; k++) {
    const x = 0.75 + k * 2.2;
    await pastille(s, confiance[k][0], x, 3.68, 0.46);
    texte(s, [{ text: confiance[k][1], options: { bold: true, breakLine: true, fontSize: 13 } }, { text: confiance[k][2] }], { x: x + 0.56, y: 3.64, w: 1.5, h: 1.2, fontSize: 11, color: C.background1 });
  }
  s.addNotes('Le téléphone écoute par fenêtres de 12 secondes. Il ne transmet pas le son : il calcule une empreinte, une suite de nombres qui décrit les pics du spectre, impossible à retransformer en musique ou en paroles. Les conversations des clients sont donc protégées. Le serveur fusionne les détections successives en une seule diffusion par passage, même avec deux téléphones dans la salle.');

  // 4. Fiabilité
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Le projet' });
  s.addText('Une reconnaissance fiable, mesurée', { placeholder: 'title' });
  texte(s, 'Titres reconnus selon le bruit ambiant (banc de 30 titres)', { x: 0.5, y: 1.15, w: 5.2, h: 0.35, fontSize: 14, bold: true });
  s.addChart(pres.charts.BAR, [{ name: 'Titres reconnus', labels: ['Musique nettement plus forte', 'Musique aussi forte', 'Conversations un peu plus fortes', 'Conversations plus fortes'], values: [100, 97, 97, 83] }], {
    x: 0.4, y: 1.5, w: 5.3, h: 3.3, barDir: 'col', chartColors: [C.accent2], barGapWidthPct: 60, showTitle: false,
    showValue: true, dataLabelPosition: 'outEnd', dataLabelFormatCode: '0" %"', dataLabelFontSize: 12, dataLabelColor: THEME.colors.dk1, dataLabelFontFace: '+mn-lt',
    valAxisMinVal: 0, valAxisMaxVal: 115, valAxisHidden: true, valGridLine: { style: 'none' }, catGridLine: { style: 'none' },
    catAxisLabelFontSize: 10, catAxisLabelColor: THEME.colors.accent5, catAxisLabelFontFace: '+mn-lt', catAxisLineShow: false, showLegend: false,
  });
  const preuves = [['24 / 24', 'extraits reconnus dans un bruit de bar simulé'], ['0', 'titre hors catalogue compté à tort'], ['60 / 60', 'fenêtres reconnues sur de vrais titres du commerce']];
  for (let k = 0; k < 3; k++) {
    const y = 1.2 + k * 1.15;
    texte(s, preuves[k][0], { x: 6.1, y, w: 3.4, h: 0.6, fontSize: 34, bold: true, color: C.accent1, fontFace: 'Cambria' });
    texte(s, preuves[k][1], { x: 6.1, y: y + 0.6, w: 3.4, h: 0.45, fontSize: 13, color: C.text2 });
  }
  texte(s, 'Mesures en laboratoire sur le prototype (salle simulée). Au Royaume-Uni, PRS for Music et PPL ont identifié jusqu\'à 95 % de la musique jouée dans les boîtes de nuit de leur pilote. Nos chiffres sont à confirmer pendant le pilote.', { x: 0.5, y: 4.8, w: 9, h: 0.38, fontSize: 10, italic: true, color: C.accent5 });
  s.addNotes('Ces chiffres viennent des tests du prototype, refaits automatiquement à chaque version. Le graphique montre le taux de reconnaissance sur 30 titres très ressemblants, selon que la musique domine ou non les conversations. Les titres absents du catalogue ne sont jamais comptés. Pour comparaison, le pilote britannique de PRS for Music et PPL en boîte de nuit a rapporté jusqu\'à 95 % de la musique jouée, et ces deux sociétés ont intégré ces données à leur répartition. Source : prsformusic.com, communiqué de 2018.');

  // ================================================================================================
  // 5. Impact culturel : rémunérer l'usage réel
  pres.addSection({ title: 'Impact' });
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Impact' });
  s.addText('Impact culturel : rémunérer l\'usage réel', { placeholder: 'title' });
  const remu = [
    ['TbMusic', 'Chaque diffusion comptée devient une part de la redevance du lieu où elle a été jouée.'],
    ['TbMicrophone2', 'Les artistes joués dans les maquis et les quartiers sont visibles, pas seulement les plus connus.'],
    ['TbUsersGroup', 'Auteurs, compositeurs, interprètes, éditeurs et producteurs sont payés selon les clés de chaque œuvre.'],
    ['TbHourglass', 'Les sommes non attribuables attendent et sont reversées dès que les droits sont documentés.'],
  ];
  for (let k = 0; k < 4; k++) {
    const y = 1.15 + k * 0.92;
    await pastille(s, remu[k][0], 0.5, y, 0.58);
    texte(s, remu[k][1], { x: 1.25, y, w: 4.25, h: 0.8, fontSize: 14, valign: 'middle' });
  }
  const flux = ['Redevance encaissée', 'Moins les frais de gestion', 'Part de chaque lieu', 'Œuvres diffusées dans ce lieu', 'Ayants droit de chaque œuvre'];
  for (let k = 0; k < flux.length; k++) {
    const y = 1.15 + k * 0.74, fin = k === flux.length - 1;
    carte(s, 6.0, y, 3.5, 0.56, 'Flux ' + (k + 1), fin ? C.accent1 : C.background2);
    texte(s, flux[k], { x: 6.15, y, w: 3.2, h: 0.56, fontSize: 14, bold: fin, valign: 'middle', align: 'center', color: fin ? C.background1 : C.text1 });
    if (!fin) s.addShape(pres.shapes.ISOSCELES_TRIANGLE, { x: 7.67, y: y + 0.6, w: 0.16, h: 0.11, rotate: 180, fill: { color: C.accent6 }, line: { type: 'none' }, objectName: 'Flèche flux ' + (k + 1) });
  }
  s.addNotes('L\'argent encaissé dans un lieu va aux œuvres jouées dans ce lieu, au prorata de leurs diffusions, puis à leurs ayants droit selon les clés. Un artiste très joué dans les maquis de Libreville reçoit sa juste part, même s\'il passe peu à la radio.');

  // 6. Répertoire national et données
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Impact' });
  s.addText('Impact culturel : un répertoire national visible', { placeholder: 'title' });
  const tRep = capture(s, path.join(imgPres, 'p-repertoire.png'), 0.55, 1.2, 5.5, 'Carte Répertoire diffusé du tableau de bord : part du national et de l\'étranger, genres et langues', 'Capture répertoire');
  texte(s, 'Capture du prototype, données de démonstration', { x: 0.5, y: 1.3 + tRep.h + 0.05, w: 5.6, h: 0.3, fontSize: 10, italic: true, color: C.accent5 });
  const indicateurs = [
    ['TbWorld', 'Part du national et de l\'étranger, par lieu, ville et période'],
    ['TbLanguage', 'Langues diffusées : fang, myènè, punu, nzébi, téké, kota…'],
    ['TbMapPin', 'Carte des lieux et heures de pointe de la diffusion'],
    ['TbFileExport', 'Exports CSV et PDF pour les bilans du ministère'],
  ];
  for (let k = 0; k < 4; k++) {
    const y = 1.15 + k * 0.88;
    await pastille(s, indicateurs[k][0], 6.45, y, 0.5, C.accent2);
    texte(s, indicateurs[k][1], { x: 7.1, y: y - 0.06, w: 2.4, h: 0.72, fontSize: 13, valign: 'middle' });
  }
  s.addNotes('Chaque œuvre est classée par origine, genre et langue. Le tableau de bord montre la part du répertoire national dans ce qui est réellement diffusé et les langues nationales entendues. C\'est un indicateur nouveau, qui permet de suivre l\'effet des actions en faveur de la création gabonaise. Les chiffres affichés sont des données de démonstration.');

  // 7. Impact social
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Impact' });
  s.addText('Impact social : revenus, équité, emplois', { placeholder: 'title' });
  const social = [
    ['TbHeartHandshake', 'Des revenus plus justes', 'Une rémunération liée au succès réel des artistes, versable par mobile money.'],
    ['TbMessages', 'Des relations apaisées', 'Barèmes publics, avis détaillés, montants vérifiables par l\'exploitant.'],
    ['TbBriefcase', 'Des emplois locaux', 'Installation et suivi des téléphones, agents de terrain, support technique.'],
    ['TbScale', 'L\'équité entre lieux', 'Des lieux comparables paient des montants comparables, sans arbitraire.'],
  ];
  for (let k = 0; k < 4; k++) {
    const x = 0.5 + k * 2.3;
    carte(s, x, 1.2, 2.1, 3.3, 'Carte ' + social[k][1]);
    await pastille(s, social[k][0], x + 0.25, 1.45, 0.65);
    texte(s, social[k][1], { x: x + 0.25, y: 2.3, w: 1.65, h: 0.7, fontSize: 16, bold: true, fontFace: 'Cambria' });
    texte(s, social[k][2], { x: x + 0.25, y: 3.05, w: 1.65, h: 1.35, fontSize: 13, color: C.text2 });
  }
  s.addNotes('Pour les artistes, souvent en situation précaire, une rémunération régulière et traçable. Pour les exploitants, un montant expliqué ligne par ligne, ce qui réduit les litiges. Le déploiement crée des emplois qualifiés locaux. Les barèmes par catégorie garantissent l\'équité entre établissements.');

  // ================================================================================================
  // 8. Prototype
  pres.addSection({ title: 'Modèle et pilote' });
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Modèle et pilote' });
  s.addText('Le prototype fonctionne aujourd\'hui', { placeholder: 'title' });
  const tTdb = capture(s, path.join(imgGuide, '01-tableau-de-bord.png'), 0.55, 1.15, 5.3, 'Tableau de bord du backoffice LAB REC', 'Capture tableau de bord');
  texte(s, 'Tableau de bord du prototype, données de démonstration', { x: 0.5, y: 1.25 + tTdb.h + 0.05, w: 5.4, h: 0.3, fontSize: 10, italic: true, color: C.accent5 });
  const fait = ['Appli Android d\'écoute, y compris hors ligne', 'Catalogue, ayants droit et clés de répartition', 'Tableau de bord, carte, fiches lieu et œuvre', 'Barèmes, avis, paiements et pénalités', 'Répartition aux ayants droit', 'Surveillance des téléphones en temps réel'];
  for (let k = 0; k < fait.length; k++) {
    const y = 1.15 + k * 0.52;
    s.addImage({ data: await icone('TbCircleCheckFilled', '#2E7D4F'), x: 6.25, y: y + 0.04, w: 0.3, h: 0.3, altText: '', objectName: 'Coche ' + (k + 1) });
    texte(s, fait[k], { x: 6.7, y, w: 2.85, h: 0.45, fontSize: 13, valign: 'middle' });
  }
  texte(s, '68 tests automatisés, tous réussis', { x: 6.25, y: 4.35, w: 3.3, h: 0.35, fontSize: 12, bold: true, color: C.accent3 });
  s.addNotes('Ce n\'est pas une maquette : la chaîne complète fonctionne, de l\'écoute sur le téléphone jusqu\'au reversement aux ayants droit. Nous pouvons en faire la démonstration à l\'issue de cette présentation.');

  // 9. Facturer les lieux
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Modèle et pilote' });
  s.addText('Facturer les lieux : un forfait selon des critères', { placeholder: 'title' });
  const tSim = capture(s, path.join(imgPres, 'p-simulateur.png'), 0.55, 1.15, 4.0, 'Détail du calcul d\'une redevance dans le simulateur : tranche de surface, coefficient de zone, majoration musique live, total', 'Capture simulateur');
  texte(s, 'Calcul détaillé dans le simulateur (barème de démonstration)', { x: 0.5, y: 1.25 + tSim.h + 0.05, w: 4.2, h: 0.3, fontSize: 10, italic: true, color: C.accent5 });
  const regles = [
    ['TbCalendarDollar', 'Un forfait connu à l\'avance', 'par mois, trimestre ou année, selon le barème du type d\'établissement.'],
    ['TbRuler2', 'Des critères vérifiables', 'catégorie, surface ou places, zone. La SACEM et la GEMA tarifent ainsi.'],
    ['TbAdjustments', 'Des ajustements publics', 'musique live ou ouverture de nuit en plus, saisonnier en moins.'],
    ['TbArrowsSplit', 'Le comptage répartit, il ne facture pas', 'les diffusions désignent les bénéficiaires ; le téléphone n\'augmente jamais la facture.'],
  ];
  for (let k = 0; k < 4; k++) {
    const y = 1.15 + k * 0.9;
    await pastille(s, regles[k][0], 5.0, y, 0.5, k === 3 ? C.accent2 : C.accent1);
    texte(s, [{ text: regles[k][1], options: { bold: true, breakLine: true } }, { text: regles[k][2], options: { color: C.text2 } }], { x: 5.65, y: y - 0.06, w: 3.85, h: 0.82, fontSize: 13 });
  }
  texte(s, 'Références : SACEM (places et taille de la commune), GEMA (surface de la salle), PRS for Music et PPL (reconnaissance musicale utilisée pour la répartition).', { x: 0.5, y: 4.82, w: 9, h: 0.35, fontSize: 10, italic: true, color: C.accent5 });
  s.addNotes('Nous retenons pour les lieux un forfait par période, calculé sur des critères objectifs : catégorie, surface ou nombre de places, zone. C\'est la pratique des grandes sociétés d\'auteurs : en France, la SACEM tarifie les bars et restaurants selon le nombre de places et la population de la commune, avec un tarif réduit pour l\'ouverture saisonnière ; en Allemagne, la GEMA selon la surface de la salle. Nous écartons la facturation à la diffusion : elle rendrait la facture imprévisible et pousserait les exploitants à débrancher le téléphone. Le comptage sert à répartir l\'argent entre les ayants droit, comme le font PRS for Music et PPL au Royaume-Uni avec leurs données de reconnaissance. Le prototype applique déjà ce mode « selon des critères ». Sources : service-public.gouv.fr (fiche Sacem), gema.de (tarifs Gaststätten), prsformusic.com.');

  // 10. Financer le service
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Modèle et pilote' });
  s.addText('Financer le service : un modèle hybride', { placeholder: 'title' });
  const ent = (t) => ({ text: t, options: { bold: true, color: THEME.colors.dk1, fill: { color: THEME.colors.lt2 }, fontSize: 11, valign: 'middle' } });
  const val = (t, retenu) => ({ text: t, options: { fontSize: 12, align: 'center', valign: 'middle', bold: retenu, color: retenu ? THEME.colors.lt1 : (t === 'Non' ? THEME.colors.accent5 : THEME.colors.dk1), fill: retenu ? { color: THEME.colors.accent1 } : undefined } });
  const lignes = [
    ['Achat de licence', 'Non', 'Oui', 'Non', 'Oui'],
    ['Abonnement par lieu', 'Oui', 'Oui', 'Non', 'Partiel'],
    ['Commission sur les perceptions', 'Oui', 'Non', 'Oui', 'Partiel'],
    ['Hybride (retenu)', 'Oui', 'Oui', 'Oui', 'Oui'],
  ];
  s.addTable([
    [ent('Modèle'), ...['Mise initiale faible', 'Coût prévisible', 'Lié aux résultats', 'Données souveraines'].map((t) => ({ ...ent(t), options: { ...ent(t).options, align: 'center' } }))],
    ...lignes.map((l, i) => {
      const retenu = i === lignes.length - 1;
      return [{ text: l[0], options: { fontSize: 12, bold: retenu, valign: 'middle', color: retenu ? THEME.colors.lt1 : THEME.colors.dk1, fill: retenu ? { color: THEME.colors.accent1 } : undefined } }, ...l.slice(1).map((t) => val(t, retenu))];
    }),
  ], { x: 0.5, y: 1.15, w: 5.6, colW: [1.84, 0.94, 0.94, 0.94, 0.94], rowH: [0.55, 0.55, 0.55, 0.55, 0.55], border: { type: 'solid', pt: 0.75, color: THEME.colors.accent6 }, fontFace: 'Calibri', margin: 0.06 });
  texte(s, 'Référence : BMAT fournit la surveillance de la musique à plus de 100 sociétés de gestion ; dans ses déploiements, les lieux ne paient généralement pas ce service.', { x: 0.5, y: 4.15, w: 5.6, h: 0.6, fontSize: 11, italic: true, color: C.accent5 });
  carte(s, 6.4, 1.15, 3.1, 3.8, 'Encadré choix', C.text1);
  texte(s, 'Notre choix', { x: 6.65, y: 1.32, w: 2.6, h: 0.35, fontSize: 16, bold: true, color: C.accent1 });
  const choix = [
    ['Pilote', 'financé par le ministère.'],
    ['Socle', 'par lieu équipé (téléphone, hébergement, maintenance), payé par le BUGADA sur ses frais de gestion.'],
    ['Intéressement', 'plafonné sur la hausse des perceptions par rapport à l\'année de référence.'],
  ];
  const yChoix = [1.8, 2.3, 3.32];
  for (let k = 0; k < 3; k++) {
    const y = yChoix[k];
    texte(s, String(k + 1), { x: 6.65, y, w: 0.3, h: 0.3, fontSize: 16, bold: true, color: C.accent1, fontFace: 'Cambria' });
    texte(s, [{ text: choix[k][0] + ' ', options: { bold: true } }, { text: choix[k][1] }], { x: 6.98, y: y + 0.02, w: 2.35, h: 0.8, fontSize: 12, color: C.background1 });
  }
  texte(s, 'Code et données réversibles : le BUGADA reste propriétaire de ses données. Montants : diapositive suivante.', { x: 6.65, y: 4.35, w: 2.7, h: 0.55, fontSize: 10, italic: true, color: C.accent6 });
  s.addNotes('Nous avons comparé quatre modèles. L\'achat de licence demande un gros investissement initial et ne garantit aucun résultat. L\'abonnement par lieu est prévisible mais déconnecté des sommes collectées. La commission seule aligne les intérêts mais rend le coût imprévisible et peut créer des dérives. Nous retenons un modèle hybride : le ministère finance le pilote ; ensuite, le BUGADA paie un socle par lieu équipé, couvert par ses frais de gestion, comme toute société d\'auteurs couvre ses coûts de collecte et de répartition ; enfin, un intéressement plafonné sur la hausse des perceptions par rapport à une année de référence aligne le prestataire sur les résultats. Les lieux ne paient rien de plus pour le téléphone, comme c\'est généralement le cas dans les déploiements de BMAT, prestataire de plus de 100 sociétés de gestion. Les montants sont présentés dans la diapositive suivante ; ils seront ajustés avec les résultats du pilote. Sources : bmat.com, sacem.lu (prélèvements pour frais de gestion).');

  // 11. Combien ça coûte — chiffres lus dans le classeur recalculé (chiffres.json), jamais saisis à la main.
  const K = JSON.parse(fs.readFileSync(path.join(__dirname, 'chiffres.json'), 'utf8'));
  const esp = (n) => String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u00A0');
  const mil = (n, d = 1) => (n / 1e6).toFixed(d).replace('.', ',');
  const postes = [
    ['Ingénierie et direction', K.sousTotaux[4]], ['Matériel (' + K.nTel + ' téléphones)', K.sousTotaux[0]], ['Terrain et missions', K.sousTotaux[2]],
    ['Répertoire et formation', K.sousTotaux[3]], ['Connexion et serveur', K.sousTotaux[1]],
  ].map(([l, v]) => [l, Math.round(v * (1 + K.imprevus) / 1e5) / 10]).sort((x, y) => y[1] - x[1]);
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Modèle et pilote' });
  s.addText('Combien ça coûte : le pilote, puis le service', { placeholder: 'title' });
  carte(s, 0.5, 1.1, 4.35, 3.66, 'Encadré pilote');
  texte(s, 'Le pilote · financé par le ministère', { x: 0.75, y: 1.25, w: 3.9, h: 0.32, fontSize: 14, bold: true, color: C.accent1 });
  texte(s, mil(K.budget) + ' M FCFA HT', { x: 0.75, y: 1.58, w: 3.9, h: 0.6, fontSize: 32, bold: true, fontFace: 'Cambria' });
  texte(s, '6 mois, ' + K.nLieux + ' lieux · ≈ ' + esp(Math.round(K.parLieu / 1e4) * 1e4) + ' F par lieu · ' + mil(K.ttc) + ' M TTC', { x: 0.75, y: 2.2, w: 3.9, h: 0.3, fontSize: 12, color: C.text2 });
  s.addChart(pres.charts.BAR, [{ name: 'Millions de FCFA HT', labels: postes.map((p) => p[0]), values: postes.map((p) => p[1]) }], {
    x: 0.6, y: 2.5, w: 4.15, h: 2.2, barDir: 'bar', chartColors: [C.accent2], barGapWidthPct: 45, showTitle: false,
    showValue: true, dataLabelPosition: 'outEnd', dataLabelFormatCode: '0.0" M"', dataLabelFontSize: 11, dataLabelColor: THEME.colors.dk1, dataLabelFontFace: '+mn-lt',
    valAxisMinVal: 0, valAxisMaxVal: Math.ceil(postes[0][1] * 1.25), valAxisHidden: true, valGridLine: { style: 'none' }, catGridLine: { style: 'none' }, catAxisOrientation: 'maxMin',
    catAxisLabelFontSize: 10, catAxisLabelColor: THEME.colors.dk2, catAxisLabelFontFace: '+mn-lt', catAxisLineShow: false, showLegend: false,
  });
  carte(s, 5.05, 1.1, 4.45, 3.66, 'Encadré service', C.text1);
  texte(s, 'Ensuite, le service · payé par le BUGADA', { x: 5.3, y: 1.25, w: 4.0, h: 0.32, fontSize: 14, bold: true, color: C.accent1 });
  texte(s, 'Tout compris : téléphone, connexion, maintenance sur place, plateforme et support.', { x: 5.3, y: 1.6, w: 4.0, h: 0.5, fontSize: 12, color: C.background1 });
  const tEnt = (t, a) => ({ text: t, options: { bold: true, fontSize: 11, color: THEME.colors.dk1, fill: { color: THEME.colors.accent6 }, align: a, valign: 'middle' } });
  const tVal = (t, a, g) => ({ text: t, options: { fontSize: 12, bold: !!g, color: g ? THEME.colors.accent1 : THEME.colors.dk1, fill: { color: THEME.colors.lt1 }, align: a, valign: 'middle' } });
  s.addTable([
    [tEnt('Lieux équipés', 'left'), tEnt('Par lieu et par mois', 'center'), tEnt('Par an', 'center')],
    ...[1, 2, 3].map((i) => [tVal(String(K.panels[i]), 'left'), tVal(esp(K.tarifs[i]) + ' F', 'center', true), tVal(mil(K.annuel[i]) + ' M F', 'center')]),
  ], { x: 5.3, y: 2.17, w: 3.95, colW: [1.15, 1.6, 1.2], rowH: [0.36, 0.34, 0.34, 0.34], border: { type: 'solid', pt: 0.75, color: THEME.colors.accent6 }, fontFace: 'Calibri', margin: 0.06 });
  await pastille(s, 'TbTrendingUp', 5.3, 3.75, 0.42);
  texte(s, [{ text: 'Plus un intéressement : ', options: { bold: true } }, { text: Math.round(K.intTaux * 100) + ' % de la hausse des perceptions, plafonné à ' + mil(K.intPlafond, 0) + ' M F par an.' }], { x: 5.85, y: 3.7, w: 3.45, h: 0.55, fontSize: 12, color: C.background1 });
  texte(s, 'Les lieux ne paient rien pour le téléphone.', { x: 5.3, y: 4.38, w: 4.0, h: 0.3, fontSize: 11, italic: true, color: C.accent6 });
  texte(s, 'Montants hors taxes en francs CFA. Hypothèses détaillées dans le classeur de chiffrage ; matériel et forfaits à confirmer par devis locaux.', { x: 0.5, y: 4.9, w: 9, h: 0.28, fontSize: 10, italic: true, color: C.accent5 });
  s.addNotes('Voici ce que cela coûte. Le pilote de six mois sur ' + K.nLieux + ' lieux revient à ' + mil(K.budget) + ' millions de francs CFA hors taxes, soit environ ' + esp(Math.round(K.eur / 100) * 100) + ' euros et ' + mil(K.ttc) + ' millions TTC, imprévus de ' + Math.round(K.imprevus * 100) + ' % compris. Le premier poste est l\'ingénierie et la direction du projet : paramétrage, import du répertoire, installation, suivi et rapport final. Viennent ensuite le terrain (techniciens, mission à Port-Gentil), puis ' + K.nTel + ' téléphones dont des appareils de secours, avec leurs supports antivol. Après le pilote, le service est facturé par lieu équipé et par mois, tout compris : ' + esp(K.tarifs[1]) + ' francs pour un panel de ' + K.panels[1] + ' lieux, soit ' + mil(K.annuel[1]) + ' millions par an ; le prix baisse quand le panel grandit, car la plateforme et l\'équipe sont partagées. Il n\'est pas nécessaire d\'équiper tous les établissements : un panel représentatif suffit pour répartir l\'argent de tous les redevables ; avec ' + esp(K.etab) + ' établissements dans le Grand Libreville, ' + K.panels[1] + ' lieux équipés représentent environ ' + esp(Math.round(K.parEtab / 1000) * 1000) + ' francs par établissement et par an. S\'y ajoute un intéressement de ' + Math.round(K.intTaux * 100) + ' % de la hausse des perceptions, plafonné à ' + mil(K.intPlafond, 0) + ' millions par an. Les envois du téléphone sont compressés : un forfait de 5 Go par mois suffit. Prix du matériel et des forfaits à confirmer par des devis locaux. Sources : prix locaux, offres Airtel Gabon, Africarrieres, Gabonreview.');

  // 12. Pilote et rôles
  s = pres.addSlide({ masterName: 'CONTENU', sectionTitle: 'Modèle et pilote' });
  s.addText('Pilote proposé et rôle de chacun', { placeholder: 'title' });
  const phases = [
    ['Préparer', '≈ 2 mois', 'Catalogue national, barèmes et règles de répartition'],
    ['Installer', '≈ 1 mois', '20 à 30 lieux à Libreville et Port-Gentil'],
    ['Mesurer', '3 mois', 'Reconnaissance, couverture, accueil des exploitants'],
    ['Décider', 'bilan partagé', 'Calendrier de déploiement national'],
  ];
  s.addShape(pres.shapes.LINE, { x: 0.8, y: 1.33, w: 6.9, h: 0, line: { color: C.accent6, width: 2 }, objectName: 'Ligne du temps' });
  for (let k = 0; k < 4; k++) {
    const x = 0.5 + k * 2.3;
    s.addShape(pres.shapes.OVAL, { x: x + 0.05, y: 1.08, w: 0.5, h: 0.5, fill: { color: k === 3 ? C.accent2 : C.accent1 }, line: { color: C.background1, width: 3 }, objectName: 'Jalon ' + (k + 1) });
    texte(s, String(k + 1), { x: x + 0.05, y: 1.08, w: 0.5, h: 0.5, fontSize: 16, bold: true, color: C.background1, align: 'center', valign: 'middle' });
    texte(s, [{ text: phases[k][0] + '  ', options: { bold: true, fontFace: 'Cambria', fontSize: 16 } }, { text: phases[k][1], options: { bold: true, color: C.accent1, fontSize: 11 } }], { x: x + 0.05, y: 1.7, w: 2.15, h: 0.35 });
    texte(s, phases[k][2], { x: x + 0.05, y: 2.07, w: 2.05, h: 0.7, fontSize: 12, color: C.text2 });
  }
  texte(s, 'Durées et nombre de lieux proposés, à arrêter ensemble.', { x: 0.5, y: 2.82, w: 9, h: 0.28, fontSize: 10, italic: true, color: C.accent5 });
  const roles = [
    ['TbBuildingBank', 'Ministère de la Culture', ['Porter le pilote auprès des exploitants', 'Fixer le cadre d\'installation et financer le pilote', 'Utiliser les indicateurs pour la politique culturelle'], C.accent2],
    ['TbCertificate', 'BUGADA', ['Fournir le catalogue et les ayants droit', 'Valider barèmes et règles de répartition', 'Désigner les agents et co-piloter l\'évaluation'], C.accent1],
  ];
  for (let k = 0; k < 2; k++) {
    const x = 0.5 + k * 4.6;
    carte(s, x, 3.2, 4.4, 1.82, 'Carte ' + roles[k][1]);
    await pastille(s, roles[k][0], x + 0.25, 3.35, 0.45, roles[k][3]);
    texte(s, roles[k][1], { x: x + 0.85, y: 3.35, w: 3.3, h: 0.45, fontSize: 15, bold: true, fontFace: 'Cambria', valign: 'middle' });
    texte(s, roles[k][2].map((t, j) => ({ text: t, options: { bullet: true, breakLine: j < roles[k][2].length - 1 } })), { x: x + 0.25, y: 3.92, w: 4.0, h: 1.05, fontSize: 13, paraSpaceAfter: 3 });
  }
  s.addNotes('Nous proposons un pilote d\'environ six mois, dont les chiffres sont une base de discussion. Il mesure en conditions réelles la fiabilité, la couverture et l\'accueil par les exploitants, et fournit les données pour ajuster les montants du modèle économique. Le succès repose sur un partenariat : le ministère apporte le portage et le cadre, le BUGADA le catalogue, les règles et les équipes de terrain, nous la plateforme et son suivi.');

  // 13. Fin
  s = pres.addSlide({ masterName: 'FIN', sectionTitle: 'Modèle et pilote' });
  s.addText('Chaque diffusion compte', { placeholder: 'title' });
  s.addText('Merci. Place aux questions et à la démonstration.', { placeholder: 'body' });
  egaliseur(s, 7.2, 4.1, [0.7, 1.8, 1.1, 2.9, 2.0, 1.3, 2.4, 1.6, 0.9]);
  s.addNotes('Merci de votre attention. Nous pouvons maintenant faire une démonstration du prototype et répondre à vos questions.');

  await pres.writeFile({ fileName: sortie });
  await applyTheme(sortie, THEME);
  console.log('écrit', sortie);
})().catch((e) => { console.error(e); process.exit(1); });
