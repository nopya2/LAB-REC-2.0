// Captures d'écran du backoffice pour le guide utilisateur.
// Usage : node captures.js <README.md> <dossier de sortie>
const fs = require('fs');
const path = require('path');
const puppeteer = require('puppeteer-core');

const [readme, sortie] = process.argv.slice(2);
const B = 'http://localhost:8080';
const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
fs.mkdirSync(sortie, { recursive: true });

// Comptes de démonstration lus dans le README (jamais affichés).
const lignes = fs.readFileSync(readme, 'utf8').split('\n');
const compte = (prefixe) => {
  const l = lignes.find((x) => x.includes('`' + prefixe + '@'));
  const champs = l.split('`');
  return { email: champs[1], password: champs[3] };
};

const TOUTES = [
  ['01-tableau-de-bord', '/tableau-de-bord'],
  ['02-catalogue', '/catalogue'],
  ['03-oeuvre', '/oeuvres/10'],
  ['04-lieux', '/lieux'],
  ['05-lieu', '/lieux/5'],
  ['06-appareils', '/appareils'],
  ['07-couverture', '/couverture'],
  ['08-diffusions', '/diffusions'],
  ['09-redevances', '/redevances'],
  ['10-avis', '/redevances/avis'],
  ['11-repartitions', '/redevances/repartitions'],
  ['12-baremes', '/redevances/baremes'],
  ['13-simulateur', '/redevances/simulateur?lieu=2'],
  ['14-ayants-droit', '/ayants-droit'],
  ['15-cles', '/cles'],
  ['16-referentiels', '/referentiels'],
  ['17-utilisateurs', '/utilisateurs'],
  ['18-reglages', '/reglages'],
  ['19-journal', '/journal'],
];
const PAGES = process.env.SEULS ? [] : TOUTES.filter(([n]) => !process.env.PAGE || n === process.env.PAGE);

const pause = (ms) => new Promise((r) => setTimeout(r, ms));

async function cliquerTexte(page, selecteur, texte) {
  const ok = await page.evaluate((s, t) => {
    const el = [...document.querySelectorAll(s)].find((e) => e.textContent.trim().includes(t));
    if (el) { el.click(); return true; }
    return false;
  }, selecteur, texte);
  if (!ok) console.warn('  introuvable :', texte);
  return ok;
}

(async () => {
  const navigateur = await puppeteer.launch({
    executablePath: CHROME,
    headless: true,
    args: ['--lang=fr-FR', '--hide-scrollbars'],
    defaultViewport: { width: 1440, height: 900, deviceScaleFactor: 1.25 },
  });
  const page = await navigateur.newPage();

  // 1. Écran de connexion, sans session.
  await page.goto(B + '/connexion', { waitUntil: 'networkidle2' });
  await pause(500);
  if (!process.env.SEULS && !process.env.PAGE) await page.screenshot({ path: path.join(sortie, '00-connexion.png') });

  // 2. Session administrateur.
  const r = await fetch(B + '/api/login', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(compte('admin')),
  });
  const { token, user } = await r.json();
  await page.evaluate((t, u) => {
    localStorage.setItem('labrec.jeton', t);
    localStorage.setItem('labrec.profil', JSON.stringify(u));
  }, token, user);

  for (const [nom, url] of PAGES) {
    await page.goto(B + url, { waitUntil: 'networkidle2', timeout: 60000 });
    await pause(1500); // animations, tuiles de carte, graphiques
    await page.screenshot({ path: path.join(sortie, nom + '.png') });
    console.log('ok', nom);
  }

  if (process.env.PAGE) { await navigateur.close(); return; }
  // 3. Quelques dialogues.
  await page.goto(B + '/catalogue', { waitUntil: 'networkidle2' });
  await pause(800);
  if (!process.env.SEULS && await cliquerTexte(page, 'button', 'Nouvelle œuvre')) {
    await pause(900);
    await page.screenshot({ path: path.join(sortie, '20-nouvelle-oeuvre.png') });
    console.log('ok 20-nouvelle-oeuvre');
  }

  await page.goto(B + '/appareils', { waitUntil: 'networkidle2' });
  await pause(800);
  if (await cliquerTexte(page, 'button', 'Enrôler un téléphone')) {
    await pause(900);
    await page.screenshot({ path: path.join(sortie, '21-code-enrolement.png') });
    console.log('ok 21-code-enrolement');
  }

  // 4. Page lieu entière (pour la vue d'ensemble).
  await page.goto(B + '/lieux/5', { waitUntil: 'networkidle2', timeout: 60000 });
  await pause(1500);
  await page.screenshot({ path: path.join(sortie, '22-lieu-complet.png'), fullPage: true, captureBeyondViewport: true, timeout: 90000 });
  console.log('ok 22-lieu-complet');

  await navigateur.close();
})().catch((e) => { console.error(e); process.exit(1); });
