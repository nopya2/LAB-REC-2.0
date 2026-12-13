# Spécification de l'empreinte acoustique LAB REC — version 1

L'empreinte est calculée **à l'identique** à deux endroits :

| Côté | Code |
|---|---|
| Téléphone (Kotlin) | [android/fingerprint/](../android/fingerprint/src/main/kotlin/com/labrec/fingerprint/) |
| Serveur (PHP) | [backend/src/Fingerprint/](../backend/src/Fingerprint/) |

Les deux implémentations sont vérifiées sur les mêmes [vecteurs de test](test-vectors/). Elles
produisent exactement les mêmes pics et les mêmes hashes : 380/380 pics et 2 211/2 211 hashes sur
`query.wav`.

**Toute modification d'un paramètre ci-dessous** impose quatre opérations, dans cet ordre :

1. incrémenter `ALGO_VERSION` des deux côtés ;
2. régénérer les vecteurs avec `bin/console app:empreinte:vecteurs` ;
3. ré-indexer le catalogue avec `bin/console app:indexer --toutes` ;
4. diffuser la nouvelle appli.

Le serveur refuse les requêtes d'une autre version, avec le code HTTP 422.

## 1. Signal d'entrée

- PCM mono, **11 025 Hz**, valeurs flottantes dans [−1, 1].
- Serveur : ffmpeg décode tout format (`-ac 1 -ar 11025 -f s16le`), puis on divise par 32 767.
- Téléphone : `AudioRecord` à 11 025 Hz si le matériel le permet. Sinon, capture à 44 100 Hz
  (ou 22 050 Hz) puis décimation par 4 (ou 2), après un filtre passe-bas RIF à fenêtre de Blackman.
- Fenêtre de requête : **12 s, toutes les 6 s**. Les fenêtres se recouvrent de moitié, si bien que
  tout passage de 6 s est entendu deux fois. Une fenêtre dont le niveau RMS est sous −60 dBFS est
  ignorée et n'est pas envoyée.

## 2. Spectrogramme

| Paramètre | Valeur |
|---|---|
| Taille de FFT `N` | 1 024 échantillons (93 ms) |
| Pas `HOP` | 256 échantillons (23,2 ms) ; trame `t` → `t × 256 / 11025` s |
| Fenêtre | Hann périodique : `w[i] = 0,5 − 0,5·cos(2πi/N)` |
| Bandes retenues | bins 6 à 480 inclus, soit ≈ 65 Hz à 5,17 kHz (475 bandes) |
| Échelle | `dB[k] = 10·log10(P[k] + 1e−20) − 20·log10(N/4)`, où `P[k]` est le carré du module de `X[k]` (une sinusoïde pleine échelle ≈ 0 dB) |

Le nombre de trames vaut `1 + ⌊(n − N) / HOP⌋`. Les échantillons restants en fin de signal sont
ignorés. La FFT réelle de taille N est calculée par une FFT complexe de taille N/2 (radix 2),
suivie d'une étape de séparation.

## 3. Pics (constellation)

Un point (trame `t`, bin `k`) est un **pic** si les trois conditions suivantes sont réunies :

1. `dB[t][k] ≥ max(dB[t][k−10 … k+10])`, c'est-à-dire un maximum sur ±10 bins dans sa trame.
   On compare avec `≥`, donc les plateaux sont acceptés.
2. `dB[t][k] ≥ max(moyenne(dB[t]) + 10 dB, −70 dB)`, la moyenne portant sur les 475 bandes. Ce
   seuil s'adapte au volume et élimine le silence.
3. Pour chaque trame `t'` de `t − 6` à `t + 6` (sauf `t`), le maximum de `dB[t']` sur
   `k−10 … k+10` ne dépasse **pas strictement** `dB[t][k]`.

Les pics sont émis triés par trame croissante, puis par bin croissant. Le bin émis est la valeur
absolue (6 … 480).

Le calcul se fait en flux : on ne garde que 13 trames en mémoire, ce qui rend la mémoire constante
quelle que soit la durée.

## 4. Hashes (paires de pics)

Pour chaque pic d'ancrage `(t1, f1)`, on parcourt les pics suivants dans l'ordre de la liste :

- on s'arrête dès que `t2 − t1 > 63` ;
- on saute un pic si `t2 − t1 < 1` (même trame) ou si `|f2 − f1| > 100` ;
- on garde au plus **6** paires par ancre (le *fan-out*).

```text
hash = (f1 & 0x1FF) << 15  |  (f2 & 0x1FF) << 6  |  (Δt & 0x3F)        // 24 bits
offset = t1                                                             // trame de l'ancre
```

La sortie est une liste de couples `(hash, offset)`. Une fenêtre de 12 s de musique en donne
typiquement de 1 500 à 3 000, soit 6 à 12 octets par couple : 20 à 40 ko en JSON, sans aucun son.

## 5. Reconnaissance (serveur)

Les empreintes du catalogue sont stockées dans la table `empreinte` : colonnes `(hash, oeuvre_id,
decalage)`, avec un index sur `hash`. Pour une requête `{(h, q)}` :

1. **Vote.** Pour chaque correspondance `h = hash`, on calcule `Δ = decalage − q`. Le score d'un
   couple (œuvre, Δ) est le nombre de **hashes distincts** qui votent pour lui. Compter les hashes
   distincts plutôt que les correspondances évite qu'une boucle rythmique, qui répète les mêmes
   hashes à intervalles réguliers, gonfle artificiellement un faux candidat.
2. **Tolérance.** On additionne les votes de Δ−1, Δ et Δ+1, car l'alignement des trames n'est
   jamais exact. On garde le meilleur Δ de chaque œuvre, puis on classe les œuvres.
3. **Décision.** Avec `s1` le meilleur score et `s2` celui de la 2ᵉ œuvre, l'extrait est reconnu si :
   - `s1 ≥ score_min` (15 par défaut) ;
   - **et** `s1 ≥ marge_min × s2` (2,0 par défaut).
4. **Confiance**, exposée comme indicateur et non utilisée pour décider :
   `(1 − e^(−s1/score_min)) × (1 − s2/s1)`.
5. **Position** dans l'œuvre : `Δ × 256 / 11025` secondes.

En SQL (PostgreSQL), les hashes de la requête passent dans deux tableaux et `unnest`, puis
`COUNT(DISTINCT q.h)` est regroupé par `(oeuvre_id, decalage − q.o)` ; seuls les groupes d'au
moins 2 votes sont conservés, et l'étape 2 est faite en PHP. Voir
`EmpreinteRepository::votes()` et `OffsetVoter`.

## 6. Mesures

Ces mesures portent sur des titres synthétiques volontairement **très ressemblants** (même
synthétiseur, même batterie, mêmes gammes), ce qui rend la discrimination plus difficile qu'avec un
vrai catalogue. Pour chaque titre, un extrait de 10 s commence à une position aléatoire, non
alignée sur les trames. Il est dégradé par `BarSimulator`, qui applique dans l'ordre :

- une réverbération de salle ;
- une enceinte et un micro bas de gamme (passe-haut 180 Hz, passe-bas 3,8 kHz) ;
- un brouhaha de 8 voix et de bruit rose, ajouté au rapport signal/bruit indiqué ;
- un gain aléatoire, un écrêtage et une quantification 16 bits.

Reproduire : `php bin/banc-empreinte 30 60`. Avec les seuils par défaut :

| SNR | Reconnus | Bon titre classé 1ᵉʳ | Score médian | Erreur de position max |
|---|---|---|---|---|
| +5 dB | 30/30 | 30/30 | 77 | 0,03 s |
| 0 dB | 29/30 | 30/30 | 62 | 0,02 s |
| −3 dB | 29/30 | 30/30 | 47 | 0,02 s |
| −6 dB | 25/30 | 30/30 | 26 | 0,03 s |

Les extraits non reconnus ne sont jamais attribués à un autre titre : ils sont rejetés parce que
leur score est sous le seuil. Sur 30 titres **hors catalogue**, 1 fenêtre est faussement reconnue,
avec un score de 15 contre 7, soit exactement le seuil. Une fausse reconnaissance isolée ne compte
pas : une diffusion n'entre dans les statistiques qu'à partir de 2 détections (`detections_min`),
et il faudrait qu'un même titre inconnu soit confondu deux fois avec la même œuvre à moins de 45 s
d'écart.

**Sur de vrais enregistrements** (3 titres du commerce de 5 à 6 min, 90 s de chaque joué dans la
salle simulée, le premier rejoué ; `bin/simuler-telephone.php` contre l'API Docker) :

| SNR | Fenêtres avec musique reconnues | Fenêtres de brouhaha seul rejetées | Diffusions comptées |
|---|---|---|---|
| 0 dB | 60/60 (scores de 24 à 220) | 12/12 (scores ≤ 5) | 4, comme attendu |
| −6 dB | 34/40 | 12/12 | 4, comme attendu |

De vrais titres se distinguent bien plus nettement que les titres synthétiques du banc : l'écart
entre un vrai titre (score ≥ 24) et du bruit (score ≤ 5) est large.

Le test automatique `tests/Fingerprint/RecognitionTest.php` (8 titres) refait cette preuve à chaque
exécution de `phpunit`.

## 7. Calibrage en conditions réelles

Les seuils par défaut ont été choisis sur le banc ci-dessus. Il faut les **recalibrer pendant un
pilote** :

1. Indexez le vrai catalogue.
2. Enregistrez quelques heures dans 3 à 5 lieux réels avec l'appli, en notant à la main la liste
   des titres réellement passés : c'est la vérité de terrain.
3. Rejouez les enregistrements avec `bin/console app:reconnaitre <fichier>`. La commande affiche,
   fenêtre par fenêtre, le score et le score du 2ᵉ candidat.
4. Fixez `score_min` juste au-dessus du meilleur score des fenêtres **sans** titre du catalogue
   (pauses, titres hors catalogue, conversations), avec une marge.
5. Vérifiez sur l'écran *Diffusions* que chaque passage réel correspond à une diffusion : les
   réglages *écart maximal* et *détections minimales* règlent la fusion et le filtrage des diffusions.

Une fenêtre ratée n'est pas grave, car une diffusion de 3 min produit environ 30 fenêtres. Le
risque principal est la **fausse reconnaissance**, qui ferait payer des droits indus. C'est
pourquoi la règle de marge et le seuil `detections_min` privilégient la précision au rappel.
