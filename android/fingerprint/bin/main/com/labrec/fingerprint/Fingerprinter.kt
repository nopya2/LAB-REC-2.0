package com.labrec.fingerprint

import com.labrec.fingerprint.FingerprintConfig.FAN_OUT
import com.labrec.fingerprint.FingerprintConfig.FFT_SIZE
import com.labrec.fingerprint.FingerprintConfig.HOP
import com.labrec.fingerprint.FingerprintConfig.MAX_BIN
import com.labrec.fingerprint.FingerprintConfig.MIN_BIN
import com.labrec.fingerprint.FingerprintConfig.PEAK_ABS_FLOOR_DB
import com.labrec.fingerprint.FingerprintConfig.PEAK_DF
import com.labrec.fingerprint.FingerprintConfig.PEAK_DT
import com.labrec.fingerprint.FingerprintConfig.PEAK_MIN_DB_ABOVE_MEAN
import com.labrec.fingerprint.FingerprintConfig.TARGET_DF
import com.labrec.fingerprint.FingerprintConfig.TARGET_DT
import com.labrec.fingerprint.FingerprintConfig.TARGET_DT_MIN
import kotlin.math.PI
import kotlin.math.abs
import kotlin.math.cos
import kotlin.math.log10
import kotlin.math.max
import kotlin.math.min

/** Un hash d'empreinte et la trame (pas de 256 échantillons) de son ancre. */
data class FingerprintHash(val hash: Int, val frame: Int)

/** Un pic du spectrogramme. */
data class Peak(val frame: Int, val bin: Int)

/**
 * Empreinte « landmark », portage exact de backend/src/Fingerprint/Fingerprinter.php.
 * Le téléphone n'envoie jamais le son : seulement la liste de [FingerprintHash].
 */
class Fingerprinter {
    private val fft = RealFft(FFT_SIZE)
    private val window = DoubleArray(FFT_SIZE) { 0.5 - 0.5 * cos(2.0 * PI * it / FFT_SIZE) }
    private val dbOffset = 20.0 * log10(FFT_SIZE / 4.0)
    private val nb = MAX_BIN - MIN_BIN + 1

    /** @param samples PCM mono 11 025 Hz dans [-1, 1]. */
    fun fingerprint(samples: DoubleArray): List<FingerprintHash> = hashPeaks(peaks(samples))

    /** Raccourci pour un enregistrement 16 bits. */
    fun fingerprint(pcm16: ShortArray, length: Int = pcm16.size): List<FingerprintHash> =
        fingerprint(DoubleArray(length) { pcm16[it] / 32767.0 })

    fun peaks(samples: DoubleArray): List<Peak> {
        val n = samples.size
        if (n < FFT_SIZE) return emptyList()
        val nFrames = 1 + (n - FFT_SIZE) / HOP
        val ring = 2 * PEAK_DT + 1
        val spec = Array(ring) { DoubleArray(nb) }
        val fmax = Array(ring) { DoubleArray(nb) }
        val cands = Array(ring) { IntArray(nb) }
        val candCount = IntArray(ring)
        val frame = DoubleArray(FFT_SIZE)
        val power = DoubleArray(FFT_SIZE / 2 + 1)
        val peaks = ArrayList<Peak>()

        fun analyse(t: Int) {
            val slot = t % ring
            val off = t * HOP
            for (i in 0 until FFT_SIZE) frame[i] = samples[off + i] * window[i]
            fft.powerSpectrum(frame, power)
            val db = spec[slot]
            var sum = 0.0
            for (k in 0 until nb) {
                val v = 10.0 * log10(power[MIN_BIN + k] + 1e-20) - dbOffset
                db[k] = v
                sum += v
            }
            val mean = sum / nb
            val mx = fmax[slot]
            for (k in 0 until nb) {
                val a = if (k - PEAK_DF < 0) 0 else k - PEAK_DF
                val b = if (k + PEAK_DF >= nb) nb - 1 else k + PEAK_DF
                var m = db[a]
                for (j in a + 1..b) if (db[j] > m) m = db[j]
                mx[k] = m
            }
            val threshold = max(mean + PEAK_MIN_DB_ABOVE_MEAN, PEAK_ABS_FLOOR_DB)
            var c = 0
            for (k in 0 until nb) {
                if (db[k] >= mx[k] && db[k] >= threshold) cands[slot][c++] = k
            }
            candCount[slot] = c
        }

        fun confirm(c: Int) {
            val from = max(0, c - PEAK_DT)
            val to = min(nFrames - 1, c + PEAK_DT)
            val slot = c % ring
            for (i in 0 until candCount[slot]) {
                val k = cands[slot][i]
                val v = spec[slot][k]
                var ok = true
                for (t in from..to) {
                    if (t != c && fmax[t % ring][k] > v) {
                        ok = false
                        break
                    }
                }
                if (ok) peaks.add(Peak(c, k + MIN_BIN))
            }
        }

        for (t in 0 until nFrames) {
            analyse(t)
            val c = t - PEAK_DT
            if (c >= 0) confirm(c)
        }
        for (c in max(0, nFrames - PEAK_DT) until nFrames) confirm(c)
        return peaks
    }

    companion object {
        fun hashPeaks(peaks: List<Peak>): List<FingerprintHash> {
            val out = ArrayList<FingerprintHash>(peaks.size * FAN_OUT)
            for (i in peaks.indices) {
                val (t1, f1) = peaks[i]
                var pairs = 0
                var j = i + 1
                while (j < peaks.size && pairs < FAN_OUT) {
                    val (t2, f2) = peaks[j]
                    val d = t2 - t1
                    if (d > TARGET_DT) break
                    if (d >= TARGET_DT_MIN && abs(f2 - f1) <= TARGET_DF) {
                        out.add(FingerprintHash(packHash(f1, f2, d), t1))
                        pairs++
                    }
                    j++
                }
            }
            return out
        }

        fun packHash(f1: Int, f2: Int, dt: Int): Int =
            ((f1 and 0x1FF) shl 15) or ((f2 and 0x1FF) shl 6) or (dt and 0x3F)
    }
}
