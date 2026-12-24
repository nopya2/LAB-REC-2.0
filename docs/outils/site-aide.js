// Génère la page publique /aide/ : accueil (téléchargement de l'APK), guide utilisateur en HTML.
// Usage : node site-aide.js <guide.md> <apk> <dossier de sortie> <adresse du serveur> [guide.pdf]
// Le dossier de sortie (aide/ à la racine du dépôt) est copié dans l'image Nginx et servi sous /aide/.
const fs = require('fs');
const path = require('path');
const { marked } = require('marked');

const [source, apk, sortie, serveur, pdf] = process.argv.slice(2);
if (!source || !apk || !sortie || !serveur) {
  console.error('Usage : node site-aide.js <guide.md> <apk> <dossier de sortie> <adresse du serveur>');
  process.exit(1);
}
const gradle = fs.readFileSync(path.join(__dirname, '../../android/app/build.gradle.kts'), 'utf8');
const version = (gradle.match(/versionName\s*=\s*"([^"]+)"/) || [])[1] || '?';
const echapper = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

fs.rmSync(sortie, { recursive: true, force: true });
fs.mkdirSync(path.join(sortie, 'images'), { recursive: true });

// --- Guide : Markdown → HTML, images copiées, sommaire à partir des titres de niveau 2.
let md = fs.readFileSync(source, 'utf8').replace(/\r/g, '');
const images = new Set();
md = md.replace(/\]\((images\/guide\/[^)\s]+)\)/g, (_, chemin) => {
  images.add(chemin);
  return '](images/' + path.basename(chemin) + ')';
});
for (const chemin of images) fs.copyFileSync(path.join(path.dirname(source), chemin), path.join(sortie, 'images', path.basename(chemin)));

const ancre = (t) => t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
const sommaire = [];
const rendu = new marked.Renderer();
rendu.heading = function ({ tokens, depth }) {
  const texte = this.parser.parseInline(tokens);
  const id = ancre(texte.replace(/<[^>]+>/g, ''));
  if (depth === 2) sommaire.push({ id, texte });
  return `<h${depth} id="${id}">${texte}</h${depth}>\n`;
};
rendu.image = ({ href, text }) => `<figure><img src="${href}" alt="${echapper(text)}" loading="lazy"><figcaption>${echapper(text)}</figcaption></figure>`;
const corps = marked.parse(md, { renderer: rendu });

const style = `
  :root { --nuit: #14213D; --orange: #E8731A; --gris: #6B7A90; --fond: #F1F3F7; }
  * { box-sizing: border-box; }
  body { margin: 0; font: 16px/1.6 Calibri, "Segoe UI", Roboto, Arial, sans-serif; color: var(--nuit); background: #fff; }
  header { background: var(--nuit); color: #fff; padding: 18px 24px; display: flex; align-items: center; gap: 12px; }
  header a { color: #fff; text-decoration: none; font-weight: bold; font-size: 20px; display: flex; align-items: center; gap: 10px; }
  header nav { margin-left: auto; display: flex; gap: 18px; font-size: 15px; }
  header nav a { font-weight: normal; font-size: 15px; color: #C9D3E0; }
  main { max-width: 900px; margin: 0 auto; padding: 24px; }
  h1, h2, h3 { font-family: Cambria, Georgia, serif; line-height: 1.25; }
  h2 { margin-top: 2.2em; padding-top: .4em; border-top: 1px solid #E3E7EE; }
  a { color: #1F5FAE; }
  table { border-collapse: collapse; width: 100%; margin: 1em 0; font-size: 15px; }
  th, td { border: 1px solid #C9D3E0; padding: 6px 10px; text-align: left; vertical-align: top; }
  th { background: var(--fond); }
  blockquote { margin: 1em 0; padding: 10px 16px; background: var(--fond); border-radius: 8px; }
  code { background: var(--fond); padding: 1px 5px; border-radius: 4px; }
  figure { margin: 1.2em 0; }
  figure img { max-width: 100%; border: 1px solid #E3E7EE; border-radius: 6px; box-shadow: 0 2px 8px rgba(20,33,61,.12); }
  figcaption { color: var(--gris); font-size: 14px; font-style: italic; }
  .sommaire { background: var(--fond); border-radius: 10px; padding: 14px 22px; columns: 2; font-size: 15px; }
  .sommaire li { break-inside: avoid; }
  .carte { background: var(--fond); border-radius: 12px; padding: 22px 26px; margin: 18px 0; }
  .bouton { display: inline-block; background: var(--orange); color: #fff; padding: 12px 22px; border-radius: 8px; text-decoration: none; font-weight: bold; font-size: 17px; margin: 0 8px 8px 0; }
  .bouton.second { background: var(--nuit); }
  .petit { color: var(--gris); font-size: 14px; }
  ol li { margin-bottom: 6px; }
  @media (max-width: 640px) { .sommaire { columns: 1; } header nav { display: none; } }
  @media print { header, .sommaire { display: none; } }
`;
const logo = '<svg viewBox="0 0 108 108" width="34" height="34" aria-hidden="true"><circle cx="54" cy="54" r="50" fill="#0B1F33" stroke="#fff" stroke-width="3"/><path fill="#E8731A" d="M28 46h6v16h-6zM40 36h6v36h-6zM52 26h6v56h-6zM64 38h6v32h-6zM76 48h6v12h-6z"/></svg>';
const page = (titre, contenu) => `<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${echapper(titre)}</title>
<style>${style}</style>
</head>
<body>
<header>
  <a href="./">${logo} LAB REC</a>
  <nav><a href="./">Télécharger l'appli</a><a href="guide.html">Guide utilisateur</a><a href="/">Backoffice</a></nav>
</header>
<main>
${contenu}
</main>
</body>
</html>
`;

fs.writeFileSync(path.join(sortie, 'guide.html'), page('Guide utilisateur LAB REC',
  (() => {
    const nav = '<nav class="sommaire"><strong>Sommaire</strong><ol>' + sommaire.map((s) => `<li><a href="#${s.id}">${s.texte.replace(/^\d+\.\s*/, '')}</a></li>`).join('') + '</ol></nav>\n';
    const i = corps.indexOf('<h2');
    return i < 0 ? nav + corps : corps.slice(0, i) + nav + corps.slice(i);
  })()));

// --- Accueil : téléchargement de l'APK et installation.
if (pdf) fs.copyFileSync(pdf, path.join(sortie, 'guide-utilisateur.pdf'));
const lienPdf = pdf ? ` <a class="bouton second" href="guide-utilisateur.pdf" download>Télécharger le guide (PDF, ${(fs.statSync(pdf).size / 1048576).toFixed(1).replace('.', ',')} Mo)</a>` : '';
fs.copyFileSync(apk, path.join(sortie, 'labrec.apk'));
const taille = (fs.statSync(apk).size / 1048576).toFixed(1).replace('.', ',');
const date = new Date().toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' });
fs.writeFileSync(path.join(sortie, 'index.html'), page('LAB REC : application Android et guide', `
<h1>Application Android LAB REC</h1>
<p>L'application d'écoute compte les musiques diffusées dans un lieu. Elle n'enregistre jamais le son :
seules des empreintes acoustiques sont envoyées au serveur.</p>

<div class="carte">
  <p><a class="bouton" href="labrec.apk" download>Télécharger l'APK</a></p>
  <p class="petit">Version ${echapper(version)} · ${taille} Mo · publiée le ${date} · Android 8 ou plus récent</p>
  <p class="petit">Serveur configuré dans l'appli : <code>${echapper(serveur)}</code></p>
</div>

<h2>Installer l'application</h2>
<ol>
  <li>Ouvrez cette page sur le téléphone et touchez <strong>Télécharger l'APK</strong>.</li>
  <li>Ouvrez le fichier téléchargé. Si Android le demande, autorisez votre navigateur à
      <strong>installer des applications inconnues</strong>, puis revenez en arrière.</li>
  <li>Touchez <strong>Installer</strong>, puis <strong>Ouvrir</strong>.</li>
  <li>Connectez le téléphone : <strong>code d'enrôlement</strong> créé dans le backoffice
      (téléphone installé dans un lieu) ou <strong>compte agent</strong> (contrôle ponctuel).</li>
  <li>Acceptez les autorisations : micro, position et notifications.</li>
</ol>
<p class="petit">Pour mettre à jour, téléchargez et installez la nouvelle version par-dessus l'ancienne :
les réglages et la file d'attente hors ligne sont conservés. Sur un parc de téléphones,
préférez l'installation par la gestion de flotte (MDM).</p>

<h2>Documentation</h2>
<p><a class="bouton second" href="guide.html">Lire le guide utilisateur</a>${lienPdf}</p>
<p class="petit">Le guide décrit le backoffice, l'application Android, les redevances et l'administration.</p>
`));

console.log(`aide générée dans ${sortie} : ${sommaire.length} chapitres, ${images.size} images, APK ${taille} Mo (version ${version})`);
