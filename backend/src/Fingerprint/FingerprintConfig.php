<?php

declare(strict_types=1);

namespace App\Fingerprint;

/**
 * Paramètres de l'algorithme d'empreinte LAB REC, version 1.
 *
 * Ces valeurs DOIVENT être identiques dans l'appli Android
 * (android/fingerprint/src/main/kotlin/.../FingerprintConfig.kt).
 * Toute modification impose de ré-indexer le catalogue : changer ALGO_VERSION.
 * Spécification complète : docs/fingerprint-spec.md
 */
final class FingerprintConfig
{
    public const ALGO_VERSION = 1;

    public const SAMPLE_RATE = 11025;
    public const FFT_SIZE = 1024;
    public const HOP = 256;

    /** Bandes de fréquences retenues (bins FFT). 6 ≈ 65 Hz, 480 ≈ 5168 Hz. */
    public const MIN_BIN = 6;
    public const MAX_BIN = 480;

    /** Demi-largeur du voisinage de maximum local : ±PEAK_DF bins, ±PEAK_DT trames. */
    public const PEAK_DF = 10;
    public const PEAK_DT = 6;

    /** Un pic doit dépasser la moyenne (dB) de sa trame d'au moins cette valeur. */
    public const PEAK_MIN_DB_ABOVE_MEAN = 10.0;

    /** Plancher absolu (dB, pleine échelle) : en dessous, on considère que c'est du silence. */
    public const PEAK_ABS_FLOOR_DB = -70.0;

    /** Zone cible des paires : de 1 à TARGET_DT trames après l'ancre, ±TARGET_DF bins. */
    public const TARGET_DT_MIN = 1;
    public const TARGET_DT = 63;
    public const TARGET_DF = 100;

    /** Nombre maximal de paires par ancre. */
    public const FAN_OUT = 6;

    public static function frameToSeconds(int $frame): float
    {
        return $frame * self::HOP / self::SAMPLE_RATE;
    }
}
