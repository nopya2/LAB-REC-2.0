package com.labrec.fingerprint

import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.sin

/**
 * FFT réelle de taille [n] (puissance de 2) via une FFT complexe de taille n/2.
 * Portage exact de backend/src/Fingerprint/RealFft.php (mêmes opérations, même ordre).
 */
class RealFft(val n: Int) {
    private val m = n shr 1
    private val bitRev = IntArray(m)
    private val twRe = DoubleArray(m shr 1)
    private val twIm = DoubleArray(m shr 1)
    private val postRe = DoubleArray(m + 1)
    private val postIm = DoubleArray(m + 1)
    private val re = DoubleArray(m)
    private val im = DoubleArray(m)

    init {
        require(n >= 4 && (n and (n - 1)) == 0) { "La taille de la FFT doit être une puissance de 2." }
        val bits = Integer.numberOfTrailingZeros(m)
        for (i in 0 until m) {
            var r = 0
            var x = i
            repeat(bits) {
                r = (r shl 1) or (x and 1)
                x = x shr 1
            }
            bitRev[i] = r
        }
        for (j in 0 until (m shr 1)) {
            val a = -2.0 * PI * j / m
            twRe[j] = cos(a)
            twIm[j] = sin(a)
        }
        for (k in 0..m) {
            val a = -2.0 * PI * k / n
            postRe[k] = cos(a)
            postIm[k] = sin(a)
        }
    }

    /** Remplit [power] (taille ≥ n/2+1) avec |X[k]|² pour k = 0..n/2. Non thread-safe. */
    fun powerSpectrum(x: DoubleArray, power: DoubleArray) {
        for (k in 0 until m) {
            val r = bitRev[k]
            re[k] = x[r shl 1]
            im[k] = x[(r shl 1) + 1]
        }
        var size = 2
        while (size <= m) {
            val half = size shr 1
            val step = m / size
            var start = 0
            while (start < m) {
                var t = 0
                for (j in 0 until half) {
                    val a = start + j
                    val b = a + half
                    val wr = twRe[t]
                    val wi = twIm[t]
                    val br = re[b] * wr - im[b] * wi
                    val bi = re[b] * wi + im[b] * wr
                    re[b] = re[a] - br
                    im[b] = im[a] - bi
                    re[a] += br
                    im[a] += bi
                    t += step
                }
                start += size
            }
            size = size shl 1
        }
        for (k in 0..m) {
            val i1 = k % m
            val i2 = (m - k) % m
            val zr = re[i1]
            val zi = im[i1]
            val cr = re[i2]
            val ci = -im[i2]
            val er = 0.5 * (zr + cr)
            val ei = 0.5 * (zi + ci)
            val or = 0.5 * (zi - ci)
            val oi = -0.5 * (zr - cr)
            val wr = postRe[k]
            val wi = postIm[k]
            val xr = er + wr * or - wi * oi
            val xi = ei + wr * oi + wi * or
            power[k] = xr * xr + xi * xi
        }
    }
}
