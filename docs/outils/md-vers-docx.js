// Convertit le guide Markdown (sous-ensemble maîtrisé) en document Word.
// Usage : node md-vers-docx.js <guide.md> <sortie.docx>
const fs = require('fs');
const path = require('path');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, Table, TableRow, TableCell, WidthType,
  ShadingType, BorderStyle, AlignmentType, ImageRun, LevelFormat, PageBreak, TableOfContents,
  Header, Footer, PageNumber, TabStopType,
} = require('docx');

const [source, sortie] = process.argv.slice(2);
const dossier = path.dirname(source);
const md = fs.readFileSync(source, 'utf8').replace(/\r/g, '').split('\n');

// Charte LAB REC : bleu nuit du menu, orange de la marque.
const NUIT = '14213D';
const ORANGE = 'C85A0A';
const GRIS = '5B6577';
const FILET = 'D5DBE3';
const FOND_TETE = 'E9EEF5';
const FOND_NOTE = 'FDF1E7';
const POLICE = 'Calibri';
const LARGEUR = 9638; // A4 21 cm − 2 × 2 cm de marges, en DXA

// --- Texte en ligne : **gras**, *italique*, `code`, [lien](cible) ----------------------------
function runs(texte, base = {}) {
  const res = [];
  const re = /(\*\*[^*]+\*\*|\*[^*]+\*|`[^`]+`|\[[^\]]+\]\([^)]+\))/g;
  let i = 0;
  for (const m of texte.matchAll(re)) {
    if (m.index > i) res.push(new TextRun({ text: texte.slice(i, m.index), ...base }));
    const t = m[0];
    if (t.startsWith('**')) res.push(...runs(t.slice(2, -2), { ...base, bold: true }));
    else if (t.startsWith('`')) res.push(new TextRun({ text: t.slice(1, -1), ...base, font: 'Consolas', size: 20, color: NUIT }));
    else if (t.startsWith('[')) res.push(new TextRun({ text: t.slice(1, t.indexOf(']')), ...base, color: ORANGE }));
    else res.push(...runs(t.slice(1, -1), { ...base, italics: true }));
    i = m.index + t.length;
  }
  if (i < texte.length) res.push(new TextRun({ text: texte.slice(i), ...base }));
  return res;
}

// --- Images : taille lue dans l'en-tête PNG ----------------------------------------------------
function image(rel, legende) {
  const fichier = path.join(dossier, rel);
  const buf = fs.readFileSync(fichier);
  const l = buf.readUInt32BE(16), h = buf.readUInt32BE(20);
  const largeurPx = 540; // ≈ 14,3 cm à 96 dpi
  const hauteurPx = Math.round((h / l) * largeurPx);
  return [
    new Paragraph({
      alignment: AlignmentType.CENTER, spacing: { before: 120, after: 60 }, keepNext: true,
      children: [new ImageRun({
        type: 'png', data: buf, transformation: { width: largeurPx, height: hauteurPx },
        altText: { title: legende, description: legende, name: path.basename(rel) },
      })],
    }),
    new Paragraph({
      alignment: AlignmentType.CENTER, spacing: { after: 200 },
      children: [new TextRun({ text: legende, italics: true, size: 18, color: GRIS })],
    }),
  ];
}

// --- Tableaux ---------------------------------------------------------------------------------
function cellules(ligne) {
  return ligne.trim().replace(/^\||\|$/g, '').split('|').map((c) => c.trim());
}

function tableau(lignes) {
  const tete = cellules(lignes[0]);
  const corps = lignes.slice(2).map(cellules);
  const n = tete.length;
  // Largeurs proportionnelles à la longueur du texte, bornées.
  const longueurs = tete.map((_, j) => Math.max(...[tete, ...corps].map((r) => (r[j] || '').replace(/[*`]/g, '').length)));
  const poids = longueurs.map((x) => Math.min(Math.max(x, 8), 70));
  const somme = poids.reduce((a, b) => a + b, 0);
  const largeurs = poids.map((p) => Math.floor((p / somme) * LARGEUR));
  largeurs[n - 1] += LARGEUR - largeurs.reduce((a, b) => a + b, 0);

  const bord = { style: BorderStyle.SINGLE, size: 4, color: FILET };
  const bords = { top: bord, bottom: bord, left: bord, right: bord };
  const cellule = (txt, j, entete) => new TableCell({
    width: { size: largeurs[j], type: WidthType.DXA },
    borders: bords,
    shading: entete ? { fill: FOND_TETE, type: ShadingType.CLEAR, color: 'auto' } : undefined,
    margins: { top: 60, bottom: 60, left: 100, right: 100 },
    children: [new Paragraph({
      spacing: { before: 0, after: 0 },
      children: runs(txt, entete ? { bold: true, color: NUIT, size: 20 } : { size: 20 }),
    })],
  });
  return new Table({
    width: { size: LARGEUR, type: WidthType.DXA },
    columnWidths: largeurs,
    rows: [
      new TableRow({ tableHeader: true, cantSplit: true, children: tete.map((t, j) => cellule(t, j, true)) }),
      ...corps.map((r) => new TableRow({ cantSplit: true, children: r.map((t, j) => cellule(t, j, false)) })),
    ],
  });
}

// --- Lecture du Markdown ------------------------------------------------------------------------
let titre = '';
let sousTitre = '';
let version = '';
const corps = [];
let i = 0;
let paragrapheEnCours = [];

function viderParagraphe() {
  if (!paragrapheEnCours.length) return;
  corps.push(new Paragraph({ spacing: { after: 140 }, children: runs(paragrapheEnCours.join(' ')) }));
  paragrapheEnCours = [];
}

while (i < md.length) {
  const l = md[i];
  if (/^# /.test(l)) { titre = l.slice(2).trim(); i++; continue; }
  if (!sousTitre && titre && /^\*[^*].*\*$/.test(l.trim())) { sousTitre = l.trim().slice(1, -1); i++; continue; }
  if (!version && titre && /^Version /.test(l)) { version = l.trim(); i++; continue; }

  if (l.trim() === '') { viderParagraphe(); i++; continue; }

  if (/^## /.test(l)) {
    viderParagraphe();
    corps.push(new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(l.slice(3).trim())] }));
    i++; continue;
  }
  if (/^### /.test(l)) {
    viderParagraphe();
    corps.push(new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(l.slice(4).trim())] }));
    i++; continue;
  }
  const img = l.match(/^!\[([^\]]*)\]\(([^)]+)\)\s*$/);
  if (img) { viderParagraphe(); corps.push(...image(img[2], img[1])); i++; continue; }

  if (/^\|/.test(l)) {
    viderParagraphe();
    const bloc = [];
    while (i < md.length && /^\|/.test(md[i])) bloc.push(md[i++]);
    corps.push(tableau(bloc));
    corps.push(new Paragraph({ spacing: { after: 120 }, children: [] }));
    continue;
  }
  if (/^> /.test(l)) {
    viderParagraphe();
    const bloc = [];
    while (i < md.length && /^> ?/.test(md[i])) bloc.push(md[i++].replace(/^> ?/, ''));
    corps.push(new Paragraph({
      spacing: { before: 120, after: 200 },
      shading: { fill: FOND_NOTE, type: ShadingType.CLEAR, color: 'auto' },
      border: {
        top: { style: BorderStyle.SINGLE, size: 4, color: 'F2C9A6', space: 6 },
        bottom: { style: BorderStyle.SINGLE, size: 4, color: 'F2C9A6', space: 6 },
        left: { style: BorderStyle.SINGLE, size: 4, color: 'F2C9A6', space: 6 },
        right: { style: BorderStyle.SINGLE, size: 4, color: 'F2C9A6', space: 6 },
      },
      indent: { left: 140, right: 140 },
      children: runs(bloc.join(' ')),
    }));
    continue;
  }
  const puce = l.match(/^- (.*)$/);
  if (puce) {
    viderParagraphe();
    corps.push(new Paragraph({ numbering: { reference: 'puces', level: 0 }, spacing: { after: 60 }, children: runs(puce[1]) }));
    i++; continue;
  }
  const num = l.match(/^\d+\. (.*)$/);
  if (num) {
    viderParagraphe();
    // Chaque liste numérotée repart de 1 : une instance de numérotation par bloc.
    const instance = corps.filter((p) => p.__liste).length + 1;
    while (i < md.length && /^\d+\. /.test(md[i])) {
      const p = new Paragraph({
        numbering: { reference: 'etapes', level: 0, instance },
        spacing: { after: 60 },
        children: runs(md[i].replace(/^\d+\. /, '')),
      });
      corps.push(p);
      i++;
    }
    const marque = new Paragraph({ spacing: { after: 60 }, children: [] });
    marque.__liste = true;
    corps.push(marque);
    continue;
  }
  paragrapheEnCours.push(l.trim());
  i++;
}
viderParagraphe();

// --- Page de garde --------------------------------------------------------------------------------
const garde = [
  new Paragraph({ spacing: { before: 2200, after: 0 }, children: [new TextRun({ text: 'LAB REC', bold: true, size: 30, color: ORANGE, characterSpacing: 40 })] }),
  new Paragraph({ spacing: { before: 120, after: 200 }, children: [new TextRun({ text: titre, bold: true, size: 64, color: NUIT })] }),
  new Paragraph({ spacing: { after: 600 }, children: [new TextRun({ text: sousTitre, size: 28, color: GRIS })] }),
  ...image('images/guide/01-tableau-de-bord.png', 'Le tableau de bord du backoffice'),
  new Paragraph({ spacing: { before: 600 }, children: [new TextRun({ text: version, size: 22, color: GRIS })] }),
  new Paragraph({ children: [new TextRun({ text: 'Destiné aux administrateurs et aux agents qui utilisent le backoffice et l\'appli Android.', size: 22, color: GRIS })] }),
  new Paragraph({ children: [new PageBreak()] }),
  new Paragraph({ spacing: { after: 200 }, children: [new TextRun({ text: 'Sommaire', bold: true, size: 36, color: NUIT })] }),
  new TableOfContents('Sommaire', { hyperlink: true, headingStyleRange: '1-1' }),
  new Paragraph({ children: [new PageBreak()] }),
];

const doc = new Document({
  creator: 'LAB REC',
  title: titre,
  description: sousTitre,
  features: { updateFields: true },
  styles: {
    default: { document: { run: { font: POLICE, size: 22 }, paragraph: { spacing: { line: 276 } } } },
    paragraphStyles: [
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: POLICE, size: 34, bold: true, color: NUIT },
        paragraph: { spacing: { before: 420, after: 160 }, keepNext: true, keepLines: true, outlineLevel: 0 } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: POLICE, size: 26, bold: true, color: ORANGE },
        paragraph: { spacing: { before: 280, after: 100 }, keepNext: true, keepLines: true, outlineLevel: 1 } },
    ],
  },
  numbering: {
    config: [
      { reference: 'puces', levels: [{ level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT,
        style: { paragraph: { indent: { left: 540, hanging: 270 } } } }] },
      { reference: 'etapes', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT,
        style: { paragraph: { indent: { left: 540, hanging: 320 } } } }] },
    ],
  },
  sections: [{
    properties: { page: { size: { width: 11906, height: 16838 }, margin: { top: 1134, bottom: 1134, left: 1134, right: 1134 } }, titlePage: true },
    headers: {
      default: new Header({ children: [new Paragraph({
        tabStops: [{ type: TabStopType.RIGHT, position: LARGEUR }],
        children: [new TextRun({ text: 'LAB REC', bold: true, size: 18, color: ORANGE }), new TextRun({ text: '\t' + titre, size: 18, color: GRIS })],
      })] }),
      first: new Header({ children: [new Paragraph({ children: [] })] }),
    },
    footers: {
      default: new Footer({ children: [new Paragraph({
        alignment: AlignmentType.RIGHT,
        children: [new TextRun({ children: ['Page ', PageNumber.CURRENT, ' sur ', PageNumber.TOTAL_PAGES], size: 18, color: GRIS })],
      })] }),
      first: new Footer({ children: [new Paragraph({ children: [] })] }),
    },
    children: [...garde, ...corps],
  }],
});

Packer.toBuffer(doc).then((b) => { fs.writeFileSync(sortie, b); console.log('écrit', sortie, Math.round(b.length / 1024), 'Ko'); });
