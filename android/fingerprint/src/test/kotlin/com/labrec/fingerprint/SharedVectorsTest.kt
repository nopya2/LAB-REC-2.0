package com.labrec.fingerprint

import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Test
import java.io.File
import java.nio.ByteBuffer
import java.nio.ByteOrder
import java.util.Properties
import kotlin.math.abs

/**
 * Le téléphone et le serveur doivent calculer EXACTEMENT les mêmes empreintes.
 * Vecteurs générés par le backend : `bin/console app:empreinte:vecteurs` → docs/test-vectors.
 *
 * 1. Sur le même WAV bruité (12 s, SNR 0 dB), Kotlin retrouve les pics et hashes de PHP.
 * 2. Les hashes calculés par Kotlin reconnaissent l'extrait parmi des références
 *    indexées par PHP (le vrai chemin de production : téléphone → serveur).
 */
class SharedVectorsTest {
    private val dir = File(System.getProperty("labrec.vectors") ?: "../../docs/test-vectors")

    private fun lire(nom: String): List<Pair<Int, Int>> =
        File(dir, nom).readLines().filter { it.isNotBlank() }.map { l ->
            val (a, b) = l.trim().split(' ')
            a.toInt() to b.toInt()
        }

    private fun lireWav(f: File): DoubleArray {
        val bb = ByteBuffer.wrap(f.readBytes()).order(ByteOrder.LITTLE_ENDIAN)
        require(String(f.readBytes(), 0, 4) == "RIFF")
        var pos = 12
        while (pos + 8 <= bb.limit()) {
            val id = String(ByteArray(4) { bb.get(pos + it) })
            val len = bb.getInt(pos + 4)
            if (id == "fmt ") {
                assertEquals(1, bb.getShort(pos + 10).toInt()) // mono
                assertEquals(FingerprintConfig.SAMPLE_RATE, bb.getInt(pos + 12))
                assertEquals(16, bb.getShort(pos + 22).toInt())
            }
            if (id == "data") return DoubleArray(len / 2) { bb.getShort(pos + 8 + 2 * it) / 32767.0 }
            pos += 8 + len + (len and 1)
        }
        error("pas de bloc data")
    }

    @Test
    fun `Kotlin calcule les memes pics et hashes que PHP`() {
        assumeTrue("Vecteurs absents : $dir", File(dir, "query.wav").exists())
        val samples = lireWav(File(dir, "query.wav"))
        val fp = Fingerprinter()

        val peaksKt = fp.peaks(samples).map { it.frame to it.bin }
        val peaksPhp = lire("query-peaks.txt")
        val hashesKt = Fingerprinter.hashPeaks(fp.peaks(samples)).map { it.hash to it.frame }
        val hashesPhp = lire("query-hashes.txt")

        val communsPics = peaksKt.toSet().intersect(peaksPhp.toSet()).size
        val communsHashes = hashesKt.toSet().intersect(hashesPhp.toSet()).size
        println("Pics : Kotlin ${peaksKt.size}, PHP ${peaksPhp.size}, communs $communsPics")
        println("Hashes : Kotlin ${hashesKt.size}, PHP ${hashesPhp.size}, communs $communsHashes")

        // Même arithmétique IEEE 754 double, mêmes opérations dans le même ordre : identique.
        assertEquals(peaksPhp, peaksKt)
        assertEquals(hashesPhp, hashesKt)
    }

    @Test
    fun `les hashes du telephone reconnaissent l'extrait parmi les references du serveur`() {
        assumeTrue("Vecteurs absents : $dir", File(dir, "query.wav").exists())
        val props = Properties().apply { File(dir, "query.properties").inputStream().use { load(it) } }
        val attendu = props.getProperty("song").toInt()
        val debut = props.getProperty("startFrame").toInt()

        // Index « serveur » : hash -> [(titre, trame)], depuis les fichiers produits par PHP.
        val index = HashMap<Int, MutableList<Pair<Int, Int>>>()
        dir.listFiles { f -> f.name.startsWith("reference-") }!!.forEach { f ->
            val id = f.name.removePrefix("reference-").removeSuffix(".txt").toInt()
            lire(f.name).forEach { (h, t) -> index.getOrPut(h) { mutableListOf() }.add(id to t) }
        }
        val requete = Fingerprinter().fingerprint(lireWav(File(dir, "query.wav")))

        // Vote sur le décalage (valeurs de hash distinctes, Δ±1 regroupés), comme le serveur.
        val vus = HashSet<Triple<Int, Int, Int>>()
        val hist = HashMap<Int, HashMap<Int, Int>>()
        for (q in requete) for ((id, tr) in index[q.hash].orEmpty()) {
            val d = tr - q.frame
            if (vus.add(Triple(id, d, q.hash))) hist.getOrPut(id) { HashMap() }.merge(d, 1, Int::plus)
        }
        val scores = hist.mapValues { (_, h) -> h.keys.map { d -> d to (h[d]!! + (h[d - 1] ?: 0) + (h[d + 1] ?: 0)) }.maxBy { it.second } }
        val classement = scores.entries.sortedByDescending { it.value.second }
        classement.forEach { println("titre ${it.key} : score ${it.value.second}, décalage ${it.value.first} trames") }

        val (top, second) = classement[0] to classement.getOrNull(1)
        assertEquals(attendu, top.key)
        assertTrue("décalage ${top.value.first} vs $debut", abs(top.value.first - debut) <= 1)
        assertTrue("score ${top.value.second} ≥ 15", top.value.second >= 15)
        assertTrue("netteté", top.value.second >= 2 * (second?.value?.second ?: 0))
    }
}
