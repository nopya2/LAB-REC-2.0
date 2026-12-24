# Générateurs de la documentation

Scripts qui produisent les documents de `docs/`. Ils tournent sous Windows avec Microsoft Office
(Word, PowerPoint, Excel), utilisé pour recalculer et exporter en PDF.

Installation : `npm install` dans ce dossier, puis Python 3 avec `openpyxl` et `pymupdf`.

| Document | Commande |
|---|---|
| Captures d'écran du guide (`docs/images/guide/`) | `node captures.js` (application démarrée sur http://localhost:8080 ; identifiants lus dans le README) |
| Images de la présentation (`img/`) | `node captures-cartes.js` |
| `guide-utilisateur.docx` | `node md-vers-docx.js`, puis `word-finaliser.ps1` (table des matières, PDF) |
| `scenario-de-test.docx` | `node scenario-test.js` |
| `chiffrage-pilote-et-exploitation.xlsx` | `python chiffrage.py <sortie.xlsx>`, puis `excel-recalc.ps1 <sortie.xlsx>` |
| Chiffres de la diapositive 11 | `python chiffres.py <classeur.xlsx> chiffres.json` (après le recalcul) |
| `presentation-ministere-bugada.pptx` | `node presentation2.js <sortie.pptx> ../images/guide img` |
| Page publique `/aide/` (dossier `aide/` : guide HTML et PDF, APK) | `node site-aide.js ../guide-utilisateur.md <app-release.apk> ../../aide http://69.62.105.6:8080 [guide.pdf]` |

La présentation lit `chiffres.json` (montants du classeur) : modifiez les hypothèses dans le
classeur ou dans `chiffrage.py`, recalculez, régénérez `chiffres.json`, puis la présentation.
`presentation2.js` applique le thème avec `apply_theme.js` de la compétence pptx de Claude
(chemin absolu en tête du script, à adapter sur un autre poste).

Contrôle visuel : `ppt-pdf.ps1` (export PDF par PowerPoint), `pdf-vers-png.py` (pages en images),
`planche.py` (planche contact).

## Publier une nouvelle version de l'appli

0. Une seule fois : créer la clé de signature avec `android/creer-cle-signature.ps1` (à lancer vous-même ;
   sauvegardez la clé et son mot de passe hors du PC). Sans elle, l'APK est signé avec la clé de debug.
1. Augmenter `versionCode` et `versionName` dans `android/app/build.gradle.kts`.
2. `./gradlew :app:assembleRelease` dans `android/` : l'APK pointe vers `http://69.62.105.6:8080`
   (`-Plabrec.serveur=…` pour une autre adresse).
3. Régénérer `aide/` avec `site-aide.js` (ligne ci-dessus).
4. Sur le serveur : `docker compose up -d --build nginx`. La page est servie sous `/aide/`.
