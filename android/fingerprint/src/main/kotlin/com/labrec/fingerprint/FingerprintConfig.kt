package com.labrec.fingerprint

/**
 * Paramètres de l'algorithme d'empreinte LAB REC, version 1.
 *
 * DOIVENT rester identiques à backend/src/Fingerprint/FingerprintConfig.php.
 * Spécification : docs/fingerprint-spec.md
 */
object FingerprintConfig {
    const val ALGO_VERSION = 1

    const val SAMPLE_RATE = 11_025
    const val FFT_SIZE = 1024
    const val HOP = 256

    const val MIN_BIN = 6
    const val MAX_BIN = 480

    const val PEAK_DF = 10
    const val PEAK_DT = 6
    const val PEAK_MIN_DB_ABOVE_MEAN = 10.0
    const val PEAK_ABS_FLOOR_DB = -70.0

    const val TARGET_DT_MIN = 1
    const val TARGET_DT = 63
    const val TARGET_DF = 100
    const val FAN_OUT = 6

    fun frameToSeconds(frame: Int): Double = frame.toDouble() * HOP / SAMPLE_RATE
}
