package com.labrec.fingerprint

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Assume.assumeTrue
import org.junit.Test
import java.io.ByteArrayOutputStream
import java.io.File
import java.nio.ByteBuffer
import java.nio.ByteOrder
import java.util.Properties
import kotlin.math.abs

/**
 * Reconnaissance et comptage hors ligne : mêmes règles que le serveur, mêmes vecteurs de test.
 * Les nombres attendus pour l'échantillonnage sont vérifiés aussi côté PHP (SurveillanceApiTest).
 */
class HorsLigneTest {
    private val dir = File(System.getProperty("labrec.vectors") ?: "../../docs/test-vectors")

    private fun lire(nom: String): List<Pair<Int, Int>> =
        File(dir, nom).readLines().filter { it.isNotBlank() }.map { l ->
            val (a, b) = l.trim().split(' ')
            a.toInt() to b.toInt()
        }

    @Test
    fun `l'echantillonnage est celui du serveur`() {
        assumeTrue("Vecteurs absents : $dir", File(dir, "query-hashes.txt").exists())
        fun retenus(nom: String) = lire(nom).count { IndexLocal.retenu(it.first, 2) }
        assertEquals(2211, lire("query-hashes.txt").size)
        assertEquals(1067, retenus("query-hashes.txt"))
        assertEquals(2445, retenus("reference-7.txt"))
        assertEquals(2489, retenus("reference-3.txt"))
        assertEquals(2898, retenus("reference-11.txt"))
    }

    @Test
    fun `l'index allege reconnait l'extrait sans le serveur`() {
        assumeTrue("Vecteurs absents : $dir", File(dir, "query.wav").exists())
        val props = Properties().apply { File(dir, "query.properties").inputStream().use { load(it) } }
        val attendu = props.getProperty("song").toInt()
        val debut = props.getProperty("startFrame").toInt()

        val refs = dir.listFiles { f -> f.name.startsWith("reference-") }!!.associate { f ->
            f.name.removePrefix("reference-").removeSuffix(".txt").toInt() to lire(f.name)
        }
        val index = IndexLocal.construire(refs.keys.sorted().map { IndexLocal.Oeuvre(it, 0, "Titre $it", "Artiste") }, refs)
        val requete = lire("query-hashes.txt").map { FingerprintHash(it.first, it.second) }

        val r = ReconnaisseurLocal(index).reconnaitre(requete)
        r.candidats.forEach { println("titre ${it.oeuvre.id} : score local ${it.score}, décalage ${it.decalageTrames}") }
        assertTrue(r.motif, r.reconnu)
        assertEquals(attendu, r.oeuvre!!.id)
        assertTrue("score ${r.score} ≥ ${index.scoreMin}", r.score >= index.scoreMin)
        assertTrue("décalage ${r.candidats[0].decalageTrames} vs $debut", abs(r.candidats[0].decalageTrames - debut) <= 1)
        assertTrue(r.confiance > 0.5)
    }

    @Test
    fun `un extrait absent de l'index n'est pas reconnu`() {
        assumeTrue("Vecteurs absents : $dir", File(dir, "query.wav").exists())
        val props = Properties().apply { File(dir, "query.properties").inputStream().use { load(it) } }
        val attendu = props.getProperty("song").toInt()
        val refs = dir.listFiles { f -> f.name.startsWith("reference-") }!!
            .map { it.name.removePrefix("reference-").removeSuffix(".txt").toInt() }
            .filter { it != attendu }
            .associateWith { lire("reference-$it.txt") }
        val index = IndexLocal.construire(refs.keys.map { IndexLocal.Oeuvre(it, 0, "T$it", "A") }, refs)
        val r = ReconnaisseurLocal(index).reconnaitre(lire("query-hashes.txt").map { FingerprintHash(it.first, it.second) })
        assertFalse(r.reconnu)
        assertNull(r.oeuvre)
    }

    @Test
    fun `lecture du format binaire servi par l'API`() {
        val o = ByteArrayOutputStream()
        fun i32(v: Int) = o.write(ByteBuffer.allocate(4).order(ByteOrder.LITTLE_ENDIAN).putInt(v).array())
        fun u16(v: Int) = o.write(ByteBuffer.allocate(2).order(ByteOrder.LITTLE_ENDIAN).putShort(v.toShort()).array())
        fun chaine(s: String) = s.toByteArray().let { u16(it.size); o.write(it) }
        o.write("LRIX".toByteArray())
        i32(1); i32(1); i32(2); i32(8)
        o.write(ByteBuffer.allocate(4).order(ByteOrder.LITTLE_ENDIAN).putFloat(2.5f).array())
        i32(45); i32(30); i32(2); i32(3)
        i32(10); i32(215); chaine("Ndoki"); chaine("Pierre Akendengué")
        i32(20); i32(0); chaine("Été"); chaine("")
        // Entrées triées par hash : (hash, trame, rang)
        for ((h, t, r) in listOf(Triple(100, 5, 0), Triple(100, 60000, 1), Triple(0xFFFFFF, 7, 1))) { i32(h); u16(t); u16(r) }

        val index = IndexLocal.lire(o.toByteArray())
        assertEquals(8, index.scoreMin)
        assertEquals(2.5f, index.margeMin)
        assertEquals(45, index.ecartMaxSecondes)
        assertEquals(30, index.toleranceSecondes)
        assertEquals(listOf(IndexLocal.Oeuvre(10, 215, "Ndoki", "Pierre Akendengué"), IndexLocal.Oeuvre(20, 0, "Été", "")), index.oeuvres)
        assertEquals(3, index.nbEntrees)
        val vus = ArrayList<Pair<Int, Int>>()
        index.pourChaque(100) { r, t -> vus += r to t }
        assertEquals(listOf(0 to 5, 1 to 60000), vus)
        vus.clear()
        index.pourChaque(0xFFFFFF) { r, t -> vus += r to t }
        assertEquals(listOf(1 to 7), vus)
        vus.clear()
        index.pourChaque(101) { r, t -> vus += r to t }
        assertTrue(vus.isEmpty())
    }

    @Test(expected = IllegalArgumentException::class)
    fun `un fichier qui n'est pas un index est refuse`() {
        IndexLocal.lire(ByteArray(64))
    }

    @Test
    fun `comptage local - fenetres chevauchantes, titre rejoue et pont tardif`() {
        val c = CompteurLocal(ecartMaxSecondes = 45, toleranceSecondes = 30)
        val base = 1_800_000_000L
        val stock = ArrayList<CompteurLocal.Diffusion>()
        var suivant = 1L
        fun detecter(debut: Long, duree: Int = 200): CompteurLocal.Resultat {
            val (d, f) = base + debut to base + debut + 12
            val fen = c.fenetreVoisines(d, f)
            val voisines = stock.filter { it.debut <= fen.last && it.fin >= fen.first }
            val r = c.enregistrer(voisines, duree, d, f)
            stock.removeAll { it.id in r.absorbees || it.id == r.cible.id }
            stock += if (r.nouvelle) r.cible.copy(id = suivant++) else r.cible
            return r
        }

        // Fenêtres de 12 s toutes les 6 s sur un titre de 200 s : une seule diffusion.
        assertTrue(detecter(0).nouvelle)
        for (t in 6L..180L step 6) assertFalse(detecter(t).nouvelle)
        assertEquals(1, stock.size)
        assertEquals(31, stock[0].nbDetections)

        // Rejoué juste après : la diffusion dépasserait 200 + 30 s, c'est une nouvelle diffusion.
        assertTrue(detecter(240).nouvelle)
        assertEquals(2, stock.size)

        // Un autre passage avec un trou au milieu (file hors ligne arrivée dans le désordre) puis le pont.
        stock.clear()
        assertTrue(detecter(1000).nouvelle)
        assertTrue(detecter(1100).nouvelle) // 88 s d'écart > 45 s
        assertEquals(2, stock.size)
        val pont = detecter(1050)
        assertFalse(pont.nouvelle)
        assertEquals(1, pont.absorbees.size)
        assertEquals(1, stock.size)
        assertEquals(base + 1000, stock[0].debut)
        assertEquals(base + 1112, stock[0].fin)
        assertEquals(3, stock[0].nbDetections)
    }
}
