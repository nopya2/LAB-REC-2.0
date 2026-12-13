package com.labrec.fingerprint

import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test
import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.sin
import kotlin.random.Random

class FingerprinterTest {
    @Test
    fun `la FFT reelle egale une DFT naive`() {
        val n = 64
        val rnd = Random(3)
        val x = DoubleArray(n) { rnd.nextDouble(-1.0, 1.0) }
        val p = DoubleArray(n / 2 + 1)
        RealFft(n).powerSpectrum(x, p)
        for (k in 0..n / 2) {
            var re = 0.0
            var im = 0.0
            for (t in 0 until n) {
                re += x[t] * cos(2 * PI * k * t / n)
                im -= x[t] * sin(2 * PI * k * t / n)
            }
            assertEquals("bin $k", re * re + im * im, p[k], 1e-9)
        }
    }

    @Test
    fun `le silence ne produit aucune empreinte`() {
        assertTrue(Fingerprinter().fingerprint(DoubleArray(12 * FingerprintConfig.SAMPLE_RATE)).isEmpty())
    }

    @Test
    fun `le hash empaquete f1 f2 et dt sur 24 bits`() {
        val h = Fingerprinter.packHash(480, 6, 63)
        assertEquals(480, h shr 15)
        assertEquals(6, (h shr 6) and 0x1FF)
        assertEquals(63, h and 0x3F)
        assertTrue(h < (1 shl 24))
    }

    @Test
    fun `une fenetre de 12 s se calcule vite`() {
        val rnd = Random(1)
        val sr = FingerprintConfig.SAMPLE_RATE
        val signal = DoubleArray(12 * sr) { i ->
            0.3 * sin(2 * PI * 440 * i / sr) + 0.2 * sin(2 * PI * (300 + 200 * (i / sr % 3)) * i / sr) + 0.05 * rnd.nextDouble(-1.0, 1.0)
        }
        val fp = Fingerprinter()
        repeat(3) { fp.fingerprint(signal) } // chauffe JIT
        val t0 = System.nanoTime()
        val h = fp.fingerprint(signal)
        val ms = (System.nanoTime() - t0) / 1e6
        println("12 s → ${h.size} hashes en %.1f ms (JVM)".format(ms))
        assertTrue(ms < 2000)
    }
}
