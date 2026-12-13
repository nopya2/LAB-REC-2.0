<?php

declare(strict_types=1);

namespace App\Catalogue;

use App\Entity\Oeuvre;
use App\Fingerprint\FingerprintConfig;
use App\Reglages\Reglages;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Index allégé du catalogue, téléchargé par les téléphones pour reconnaître et compter les titres hors ligne.
 *
 * Seule une empreinte sur FACTEUR est gardée, choisie par une règle déterministe sur la valeur du hash
 * (retenu()) que le téléphone applique aussi aux empreintes de ses extraits : les correspondances restent
 * alignées, le score est simplement divisé par FACTEUR environ (d'où un score minimal local réduit d'autant).
 * Le serveur reste la référence : il recompte tout à la synchronisation.
 *
 * Format binaire (petit-boutiste), spécifié dans docs/hors-ligne-et-surveillance.md :
 *   en-tête  : « LRIX », format, algoVersion, facteur, scoreMin, margeMin (float32), écartMax, tolérance,
 *              nbOeuvres, nbEntrées (int32)
 *   œuvres   : id (int32), durée en s (int32, 0 = inconnue), titre et artiste (uint16 longueur + UTF-8)
 *   entrées  : triées par hash : hash (uint32), trame (uint16), rang de l'œuvre (uint16)
 * Le fichier est servi compressé (gzip).
 */
final class IndexLocal
{
    public const FORMAT = 1;
    public const FACTEUR = 2;
    public const MAGIC = 'LRIX';
    /** Le score local est d'environ score / FACTEUR : on n'accepte pas moins de ce plancher. */
    private const SCORE_MIN_PLANCHER = 5;

    public function __construct(
        private readonly Connection $db,
        private readonly Reglages $reglages,
        private readonly Filesystem $fs,
        #[Autowire('%kernel.project_dir%/var/storage/index-local')] private readonly string $dossier,
    ) {
    }

    /** Règle d'échantillonnage commune au serveur et au téléphone (hash de 24 bits, positif). */
    public static function retenu(int $hash, int $facteur = self::FACTEUR): bool
    {
        return (($hash ^ ($hash >> 6) ^ ($hash >> 15)) % $facteur) === 0;
    }

    /** Score minimal à appliquer sur le téléphone, pour le score serveur donné. */
    public static function scoreMinLocal(int $scoreMinServeur): int
    {
        return max(self::SCORE_MIN_PLANCHER, (int) ceil($scoreMinServeur / self::FACTEUR));
    }

    /** Change dès qu'une œuvre est indexée, modifiée ou retirée, ou qu'un réglage de reconnaissance change. */
    public function version(): string
    {
        $oeuvres = $this->db->fetchAllNumeric(
            'SELECT id, titre, artiste, duree_secondes, nb_empreintes, indexee_le FROM oeuvre WHERE statut_indexation = :s ORDER BY id',
            ['s' => Oeuvre::STATUT_INDEXEE],
        );
        $seuils = $this->reglages->seuils();
        $comptage = $this->reglages->comptage();

        return substr(md5(json_encode([
            self::FORMAT, FingerprintConfig::ALGO_VERSION, self::FACTEUR, $seuils->scoreMin, $seuils->margeMin,
            $comptage->ecartMaxSecondes, $comptage->toleranceDureeSecondes, $oeuvres,
        ], \JSON_THROW_ON_ERROR)), 0, 16);
    }

    /** @return array{0: string, 1: string} [version, chemin du fichier .bin.gz], construit au besoin */
    public function fichier(): array
    {
        $version = $this->version();
        $chemin = "{$this->dossier}/index-$version.bin.gz";
        if (!is_file($chemin)) {
            $this->fs->mkdir($this->dossier);
            $tmp = $chemin.'.'.bin2hex(random_bytes(4)).'.tmp';
            file_put_contents($tmp, gzencode($this->construire(), 6));
            $this->fs->rename($tmp, $chemin, true);
            foreach (glob("{$this->dossier}/index-*.bin.gz") ?: [] as $ancien) {
                if ($ancien !== $chemin) {
                    @unlink($ancien);
                }
            }
        }

        return [$version, $chemin];
    }

    /** Contenu binaire non compressé. */
    public function construire(): string
    {
        $oeuvres = $this->db->fetchAllAssociative(
            'SELECT id, titre, artiste, duree_secondes FROM oeuvre WHERE statut_indexation = :s ORDER BY id',
            ['s' => Oeuvre::STATUT_INDEXEE],
        );
        if (\count($oeuvres) > 0xFFFF) {
            throw new \LengthException('Index local limité à 65 535 œuvres.');
        }
        $rangs = [];
        $blocOeuvres = '';
        foreach ($oeuvres as $i => $o) {
            $rangs[(int) $o['id']] = $i;
            $blocOeuvres .= pack('VV', (int) $o['id'], max(0, (int) round((float) $o['duree_secondes'])))
                .self::chaine((string) $o['titre']).self::chaine((string) $o['artiste']);
        }

        $entrees = fopen('php://temp/maxmemory:33554432', 'w+b');
        \assert($entrees !== false);
        $nb = 0;
        $lignes = $this->db->executeQuery('SELECT hash, decalage, oeuvre_id FROM empreinte ORDER BY hash, oeuvre_id, decalage')->iterateNumeric();
        foreach ($lignes as [$hash, $trame, $oeuvreId]) {
            $hash = (int) $hash;
            $trame = (int) $trame;
            $rang = $rangs[(int) $oeuvreId] ?? null;
            // Trame sur 16 bits : 65 535 trames ≈ 25 min de musique, bien au-delà d'un titre courant.
            if ($rang === null || $trame < 0 || $trame > 0xFFFF || !self::retenu($hash)) {
                continue;
            }
            fwrite($entrees, pack('Vvv', $hash, $trame, $rang));
            ++$nb;
        }

        $seuils = $this->reglages->seuils();
        $comptage = $this->reglages->comptage();
        $entete = self::MAGIC.pack('VVVV', self::FORMAT, FingerprintConfig::ALGO_VERSION, self::FACTEUR, self::scoreMinLocal($seuils->scoreMin))
            .pack('g', $seuils->margeMin)
            .pack('VVVV', $comptage->ecartMaxSecondes, $comptage->toleranceDureeSecondes, \count($oeuvres), $nb);

        rewind($entrees);
        $contenu = $entete.$blocOeuvres.stream_get_contents($entrees);
        fclose($entrees);

        return $contenu;
    }

    private static function chaine(string $s): string
    {
        $s = mb_strcut($s, 0, 0xFFFF, 'UTF-8');

        return pack('v', \strlen($s)).$s;
    }
}
