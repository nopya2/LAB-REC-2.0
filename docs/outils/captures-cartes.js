// Captures de cartes (cards) précises du backoffice pour la présentation.
// Usage : node captures-cartes.js <README.md> <dossier de sortie>
const fs = require('fs');
const path = require('path');
const puppeteer = require('puppeteer-core');

const [readme, sortie] = process.argv.slice(2);
const B = 'http://localhost:8080';
fs.mkdirSync(sortie, { recursive: true });
const lignes = fs.readFileSync(readme, 'utf8').split('\n');
const l = lignes.find((x) => x.includes('`admin@'));
const [, email, , password] = l.split('`');

const CIBLES = [
  ['p-repertoire', '/tableau-de-bord', 'Répertoire diffusé'],
  ['p-carte', '/tableau-de-bord', 'Carte des lieux'],
  ['p-heures', '/lieux/5', 'Heures de pointe'],
];

(async () => {
  const nav = await puppeteer.launch({
    executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true,
    args: ['--lang=fr-FR', '--hide-scrollbars'], defaultViewport: { width: 1440, height: 1000, deviceScaleFactor: 2 },
  });
  const page = await nav.newPage();
  await page.goto(B + '/connexion', { waitUntil: 'networkidle2' });
  const r = await fetch(B + '/api/login', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email, password }) });
  const { token, user } = await r.json();
  await page.evaluate((t, u) => { localStorage.setItem('labrec.jeton', t); localStorage.setItem('labrec.profil', JSON.stringify(u)); }, token, user);

  for (const [nom, url, titre] of CIBLES) {
    await page.goto(B + url, { waitUntil: 'networkidle2', timeout: 60000 });
    await new Promise((res) => setTimeout(res, 1500));
    const trouve = await page.evaluate((t) => {
      const h = [...document.querySelectorAll('.card-title, h3')].find((e) => e.textContent.trim().startsWith(t));
      const carte = h && h.closest('.card');
      if (!carte) return false;
      carte.setAttribute('data-capture', '1');
      carte.scrollIntoView({ block: 'center' });
      return true;
    }, titre);
    if (!trouve) { console.warn('introuvable', titre); continue; }
    await new Promise((res) => setTimeout(res, 1500));
    const el = await page.$('[data-capture="1"]');
    await el.screenshot({ path: path.join(sortie, nom + '.png') });
    await page.evaluate(() => document.querySelector('[data-capture]')?.removeAttribute('data-capture'));
    console.log('ok', nom);
  }
  await nav.close();
})().catch((e) => { console.error(e); process.exit(1); });
