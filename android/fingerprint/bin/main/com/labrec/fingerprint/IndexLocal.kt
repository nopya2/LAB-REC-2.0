package com.labrec.fingerprint

import java.nio.ByteBuffer
import java.nio.ByteOrder

/**
 * Index allégé du catalogue, téléchargé depuis GET /api/catalogue/index-local, pour reconnaître hors ligne.
 *
 * Le serveur n'y garde qu'une empreinte sur [facteur] (règle [retenu], identique côté PHP) ; le téléphone
 * applique la même règle aux empreintes de ses extraits, donc les correspondances restent alignées et le score
 * local vaut environ la moitié du score serveur — d'où un seuil [scoreMin] abaissé en conséquence.
 *
 * Format binaire (petit-boutiste) :
 * ```
 * "LRIX" | format i32 | algoVersion i32 | facteur i32 | scoreMin i32 | margeMin f32
 *        | ecartMax i32 | tolerance i32 | nbOeuvres i32 | nbEntrees i32          (40 octets)
 * œuvres  : id i32 | durée s i32 (0 = inconnue) | titre (u16 + UTF-8) | artiste (u16 + UTF-8)
 * entrées : hash u32 | trame u16 | rang de l'œuvre u16, triées par hash
 * ```
 */
class IndexLocal private constructor(
    val algoVersion: Int,
    val facteur: Int,
    val scoreMin: Int,
    val margeMin: Float,
    val ecartMaxSecondes: Int,
    val toleranceSecondes: Int,
    val oeuvres: List<Oeuvre>,
    private val hashes: IntArray,
    private val trames: IntArray,
    private val rangs: IntArray,
) {
    data class Oeuvre(val id: Int, val dureeSecondes: Int, val titre: String, val artiste: String)

    val nbEntrees: Int get() = hashes.size

    /** Premier indice dont le hash est ≥ [h] (recherche dichotomique sur le tableau trié). */
    private fun borneInf(h: Int): Int {
        var lo = 0
        var hi = hashes.size
        while (lo < hi) {
            val m = (lo + hi) ushr 1
            if (hashes[m] < h) lo = m + 1 else hi = m
        }
        return lo
    }

    /** Appelle [f] (rang de l'œuvre, trame de référence) pour chaque entrée du hash [h]. */
    inline fun pourChaque(h: Int, f: (rang: Int, trame: Int) -> Unit) {
        var i = debut(h)
        while (i < taille() && hash(i) == h) {
            f(rang(i), trame(i))
            i++
        }
    }

    @PublishedApi internal fun debut(h: Int) = borneInf(h)
    @PublishedApi internal fun taille() = hashes.size
    @PublishedApi internal fun hash(i: Int) = hashes[i]
    @PublishedApi internal fun trame(i: Int) = trames[i]
    @PublishedApi internal fun rang(i: Int) = rangs[i]

    companion object {
        const val FORMAT = 1
        private const val MAGIC = "LRIX"

        /**
         * Règle d'échantillonnage commune au serveur (IndexLocal::retenu en PHP) et au téléphone.
         * Les hashes font 24 bits, toujours positifs : `ushr` et `%` donnent le même résultat qu'en PHP.
         */
        fun retenu(hash: Int, facteur: Int): Boolean = ((hash xor (hash ushr 6) xor (hash ushr 15)) % facteur) == 0

        fun lire(octets: ByteArray): IndexLocal {
            val bb = ByteBuffer.wrap(octets).order(ByteOrder.LITTLE_ENDIAN)
            require(octets.size >= 40 && String(octets, 0, 4, Charsets.US_ASCII) == MAGIC) { "Fichier d'index invalide" }
            bb.position(4)
            val format = bb.int
            require(format == FORMAT) { "Format d'index $format non pris en charge (attendu $FORMAT)" }
            val algo = bb.int
            val facteur = bb.int
            val scoreMin = bb.int
            val marge = bb.float
            val ecart = bb.int
            val tolerance = bb.int
            val nbOeuvres = bb.int
            val nbEntrees = bb.int
            require(facteur >= 1 && nbOeuvres >= 0 && nbEntrees >= 0) { "En-tête d'index incohérent" }

            fun chaine(): String {
                val n = bb.short.toInt() and 0xFFFF
                val b = ByteArray(n)
                bb.get(b)
                return String(b, Charsets.UTF_8)
            }
            val oeuvres = List(nbOeuvres) { Oeuvre(bb.int, bb.int, chaine(), chaine()) }

            require(bb.remaining() >= nbEntrees * 8L) { "Index tronqué" }
            val h = IntArray(nbEntrees)
            val t = IntArray(nbEntrees)
            val r = IntArray(nbEntrees)
            for (i in 0 until nbEntrees) {
                h[i] = bb.int
                t[i] = bb.short.toInt() and 0xFFFF
                r[i] = bb.short.toInt() and 0xFFFF
                require(r[i] < nbOeuvres) { "Rang d'œuvre hors limites" }
            }
            return IndexLocal(algo, facteur, scoreMin, marge, ecart, tolerance, oeuvres, h, t, r)
        }

        /** Construit un index en mémoire (tests) à partir de (id, durée, titre, artiste) et de paires (hash, trame) par œuvre. */
        fun construire(
            oeuvres: List<Oeuvre>,
            empreintes: Map<Int, List<Pair<Int, Int>>>,
            facteur: Int = 2,
            scoreMin: Int = 8,
            margeMin: Float = 2f,
            ecartMax: Int = 45,
            tolerance: Int = 30,
        ): IndexLocal {
            val rangDe = oeuvres.withIndex().associate { (i, o) -> o.id to i }
            val entrees = empreintes.flatMap { (id, l) -> l.filter { retenu(it.first, facteur) }.map { Triple(it.first, it.second, rangDe.getValue(id)) } }
                .sortedWith(compareBy({ it.first }, { it.third }, { it.second }))
            return IndexLocal(
                FingerprintConfig.ALGO_VERSION, facteur, scoreMin, margeMin, ecartMax, tolerance, oeuvres,
                IntArray(entrees.size) { entrees[it].first }, IntArray(entrees.size) { entrees[it].second }, IntArray(entrees.size) { entrees[it].third },
            )
        }
    }
}
