<?php

/**
 * Simule un téléphone LAB REC posé dans un maquis, de bout en bout contre une API réelle.
 *
 * Joue une playlist dans une « salle » simulée (réverbération, micro de téléphone, brouhaha),
 * le premier titre étant rejoué à la fin ; découpe la captation en fenêtres de 12 s toutes les
 * 6 s, calcule les empreintes avec le même algorithme que l'appli Android et les envoie à
 * POST /api/match. Affiche enfin ce que le backoffice comptabilise.
 *
 * Usage :
 *   php bin/simuler-telephone.php [--url=http://localhost:8080] [--lieu=ID] [--snr=0] [--extrait=90] [--debut=30] [fichier…]
 *
 *   fichier…   fichiers audio à jouer (WAV ; MP3/M4A… si ffmpeg est disponible) ;
 *              par défaut les 3 premiers WAV de public/demo (voir app:demo:generer).
 *   --lieu     identifiant du lieu (défaut : le premier lieu actif). Deux simulations dans le même
 *              lieu se chevauchent dans le temps et sont donc fusionnées, comme deux téléphones.
 *   --extrait  secondes jouées de chaque titre (0 = en entier), à partir de --debut.
 *   Identifiants : LABREC_EMAIL / LABREC_PASSWORD (défaut agent@labrec.local / agent1234).
 */

declare(strict_types=1);

use App\Demo\BarSimulator;
use App\Demo\Rng;
use App\Fingerprint\FingerprintConfig;
use App\Fingerprint\Fingerprinter;
use App\Indexation\AudioDecoder;

require dirname(__DIR__).'/vendor/autoload.php';

$opts = getopt('', ['url:', 'lieu:', 'snr:', 'extrait:', 'debut:'], $reste);
$url = rtrim($opts['url'] ?? 'http://localhost:8080', '/');
$snr = (float) ($opts['snr'] ?? 0);
$extrait = (int) ($opts['extrait'] ?? 90);
$debutExtrait = (int) ($opts['debut'] ?? 30);
$fichiers = array_slice($argv, $reste);
$email = getenv('LABREC_EMAIL') ?: 'agent@labrec.local';
$mdp = getenv('LABREC_PASSWORD') ?: 'agent1234';
$sr = FingerprintConfig::SAMPLE_RATE;

function http(string $methode, string $url, ?array $corps = null, ?string $jeton = null): array
{
    $ch = curl_init($url);
    $entetes = ['Accept: application/json', 'Content-Type: application/json'];
    if ($jeton) {
        $entetes[] = 'Authorization: Bearer '.$jeton;
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $entetes, CURLOPT_TIMEOUT => 60,
    ]);
    if ($corps !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps));
    }
    $r = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($r === false || $code >= 400) {
        fwrite(STDERR, "HTTP $code sur $methode $url : ".($r ?: curl_error($ch))."\n");
        exit(1);
    }

    return json_decode((string) $r, true) ?? [];
}

// 1. Connexion et choix du lieu, comme l'appli.
$jeton = http('POST', "$url/api/login", ['email' => $email, 'password' => $mdp])['token'];
$lieux = http('GET', "$url/api/lieux?actif=true", null, $jeton);
if ($lieux === []) {
    fwrite(STDERR, "Aucun lieu actif : lancez « bin/console app:installer --demo ».\n");
    exit(1);
}
$lieu = isset($opts['lieu']) ? (array_values(array_filter($lieux, fn ($l) => $l['id'] === (int) $opts['lieu']))[0] ?? null) : $lieux[0];
if ($lieu === null) {
    fwrite(STDERR, "Lieu {$opts['lieu']} introuvable ou inactif.\n");
    exit(1);
}
echo "Connecté en tant que $email — lieu : {$lieu['nom']} (#{$lieu['id']})\n";

// 2. Playlist : chaque titre suivi de 20 s de brouhaha seul ; le 1er titre est rejoué à la fin.
if ($fichiers === []) {
    $fichiers = array_slice(glob(dirname(__DIR__).'/public/demo/*.wav') ?: [], 0, 3);
    if (count($fichiers) < 2) {
        fwrite(STDERR, "Pas de fichiers de démo : lancez « bin/console app:demo:generer » ou passez des fichiers.\n");
        exit(1);
    }
}
$fichiers[] = $fichiers[0];
$decodeur = new AudioDecoder(getenv('FFMPEG_BIN') ?: 'ffmpeg');
$rng = new Rng(99);
$fp = new Fingerprinter();
$appareil = 'simulateur-'.bin2hex(random_bytes(4));
$secondesJouees = 0;
$attendu = [];
$fenetres = [];   // [t (s), hashes, offsets]

echo sprintf("Salle simulée : réverbération, micro, brouhaha à SNR %+.0f dB\n", $snr);
foreach ($fichiers as $f) {
    $pcm = str_ends_with(strtolower($f), '.wav') ? AudioDecoder::lireWav($f) : $decodeur->decoder($f);
    if ($extrait > 0 && count($pcm) > ($debutExtrait + $extrait) * $sr) {
        $pcm = array_slice($pcm, $debutExtrait * $sr, $extrait * $sr);
    }
    $segment = array_merge($pcm, array_fill(0, 20 * $sr, 0.0));
    unset($pcm);
    $capte = BarSimulator::record($segment, $snr, $rng);
    $duree = intdiv(count($capte), $sr);
    printf("  %4d s → %4d s : %s\n", $secondesJouees, $secondesJouees + $duree - 20, basename($f));
    $attendu[basename($f)] = ($attendu[basename($f)] ?? 0) + 1;
    // Le téléphone capture 12 s toutes les 6 s, sans interruption d'un titre à l'autre.
    for ($t = 0; $t + 6 * $sr <= count($capte); $t += 6 * $sr) {
        $h = $fp->fingerprint(array_slice($capte, $t, 12 * $sr));
        $fenetres[] = [$secondesJouees + intdiv($t, $sr), array_column($h, 0), array_column($h, 1)];
    }
    $secondesJouees += $duree;
    unset($capte, $segment);
}

// 3. Envoi des fenêtres, horodatées comme si la séance venait de se terminer.
$debutSeance = new DateTimeImmutable(sprintf('-%d seconds', $secondesJouees + 60), new DateTimeZone('UTC'));
$reconnues = 0;
echo "\nFenêtres envoyées à /api/match :\n";
foreach ($fenetres as [$t, $hashes, $offsets]) {
    $r = http('POST', "$url/api/match", [
        'lieuId' => $lieu['id'], 'appareilId' => $appareil,
        'capturedAt' => $debutSeance->modify("+$t seconds")->format(DATE_ATOM),
        'dureeSecondes' => 12, 'algoVersion' => FingerprintConfig::ALGO_VERSION,
        'hashes' => $hashes, 'offsets' => $offsets,
        'latitude' => $lieu['latitude'] ?? null, 'longitude' => $lieu['longitude'] ?? null,
        'modele' => 'Simulateur PHP', 'versionAppli' => 'sim-1',
    ], $jeton);
    $reconnues += $r['reconnu'] ? 1 : 0;
    printf("  %4d s  %4d hashes  %-40s %3d/%-3d %s\n", $t, count($hashes),
        $r['reconnu'] ? mb_strimwidth($r['oeuvre']['titre'], 0, 30, '…').' @'.round($r['decalageSecondes']).' s' : '— '.$r['motif'],
        $r['score'], $r['scoreSecond'],
        ($r['diffusion']['nouvelle'] ?? false) ? '← nouvelle diffusion #'.$r['diffusion']['id'] : '');
}

// 4. Ce que le backoffice comptabilise pour ce téléphone.
$idAppareil = http('GET', "$url/api/appareils?identifiant=$appareil", null, $jeton)[0]['id'];
$diffusions = http('GET', "$url/api/diffusions?appareil=/api/appareils/$idAppareil&order[debut]=asc", null, $jeton);
printf("\n%d/%d fenêtres reconnues. Diffusions enregistrées par ce téléphone :\n", $reconnues, count($fenetres));
foreach ($diffusions as $d) {
    printf("  %s → %s  %-32s %3d détections  confiance %.2f\n",
        substr($d['debut'], 11, 8), substr($d['fin'], 11, 8),
        mb_strimwidth($d['oeuvre']['titre'] ?? '?', 0, 32, '…'), $d['nbDetections'], $d['scoreConfiance']);
}
echo 'Attendu : '.implode(', ', array_map(fn ($k, $n) => "$k × $n", array_keys($attendu), $attendu))."\n";
