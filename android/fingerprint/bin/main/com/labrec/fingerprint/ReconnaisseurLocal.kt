package com.labrec.fingerprint

import kotlin.math.exp
import kotlin.math.max
import kotlin.math.roundToInt

/**
 * Reconnaissance sur le téléphone, avec l'index allégé : même vote et même décision que le serveur
 * (EmpreinteRepository::votes, OffsetVoter, MatchDecider), avec les seuils fournis par l'index.
 *
 * Le résultat est provisoire : la fenêtre part quand même dans la file d'envoi, et le serveur, qui fait foi,
 * la recompte avec l'index complet au retour du réseau.
 */
class ReconnaisseurLocal(private val index: IndexLocal) {

    data class Candidat(val oeuvre: IndexLocal.Oeuvre, val score: Int, val decalageTrames: Int)

    data class Resultat(
        val oeuvre: IndexLocal.Oeuvre?,
        val score: Int,
        val scoreSecond: Int,
        val confiance: Double,
        val motif: String,
        val candidats: List<Candidat> = emptyList(),
    ) {
        val reconnu: Boolean get() = oeuvre != null
    }

    /** [empreintes] : celles de l'extrait, telles que calculées par [Fingerprinter] (toutes ; l'échantillonnage est fait ici). */
    fun reconnaitre(empreintes: List<FingerprintHash>): Resultat {
        val candidats = classer(voter(empreintes))
        return decider(candidats)
    }

    /**
     * Votes (rang d'œuvre, Δ, nombre de hashes DISTINCTS de l'extrait alignés sur Δ), au moins 2,
     * les 400 plus forts — comme la requête SQL du serveur.
     */
    internal fun voter(empreintes: List<FingerprintHash>): List<Triple<Int, Int, Int>> {
        // Une clé 64 bits par correspondance : rang (16 bits) | Δ + 2^17 (18 bits) | hash (24 bits).
        // Après tri, les doublons (même hash, même Δ) sont contigus et ne comptent qu'une fois.
        var cles = LongArray(1024)
        var n = 0
        for (q in empreintes) {
            if (!IndexLocal.retenu(q.hash, index.facteur)) continue
            index.pourChaque(q.hash) { rang, trame ->
                if (n == cles.size) cles = cles.copyOf(n * 2)
                val delta = trame - q.frame + DECALAGE_DELTA
                cles[n++] = (rang.toLong() shl 42) or (delta.toLong() shl 24) or (q.hash.toLong() and 0xFFFFFF)
            }
        }
        if (n == 0) return emptyList()
        cles.sort(0, n)

        val votes = ArrayList<Triple<Int, Int, Int>>()
        var i = 0
        while (i < n) {
            val groupe = cles[i] ushr 24
            var distincts = 0
            var precedent = -1L
            while (i < n && (cles[i] ushr 24) == groupe) {
                if (cles[i] != precedent) distincts++
                precedent = cles[i]
                i++
            }
            if (distincts >= 2) {
                votes += Triple((groupe ushr 18).toInt(), (groupe and 0x3FFFF).toInt() - DECALAGE_DELTA, distincts)
            }
        }
        votes.sortByDescending { it.third }
        return if (votes.size > LIMITE_VOTES) votes.subList(0, LIMITE_VOTES) else votes
    }

    /** OffsetVoter : score d'une œuvre = votes sur son meilleur Δ, Δ−1 et Δ+1 compris ; 5 meilleures. */
    internal fun classer(votes: List<Triple<Int, Int, Int>>, limite: Int = 5): List<Candidat> {
        val hist = LinkedHashMap<Int, HashMap<Int, Int>>()
        for ((rang, d, c) in votes) hist.getOrPut(rang) { HashMap() }.merge(d, c, Int::plus)
        val candidats = hist.map { (rang, deltas) ->
            var meilleur = 0
            var meilleurDelta = 0
            for ((d, c) in deltas) {
                val s = c + (deltas[d - 1] ?: 0) + (deltas[d + 1] ?: 0)
                if (s > meilleur || (s == meilleur && d < meilleurDelta)) {
                    meilleur = s
                    meilleurDelta = d
                }
            }
            Candidat(index.oeuvres[rang], meilleur, meilleurDelta)
        }
        return candidats.sortedWith(compareByDescending<Candidat> { it.score }.thenBy { it.decalageTrames }).take(limite)
    }

    /** MatchDecider : score ≥ scoreMin et score ≥ margeMin × score du 2e. */
    internal fun decider(candidats: List<Candidat>): Resultat {
        val top = candidats.firstOrNull() ?: return Resultat(null, 0, 0, 0.0, "aucun hash commun")
        val second = candidats.getOrNull(1)?.score ?: 0
        val force = 1 - exp(-top.score.toDouble() / max(1, index.scoreMin))
        val nettete = if (top.score > 0) 1 - second.toDouble() / top.score else 0.0
        val confiance = (max(0.0, force * nettete) * 1000).roundToInt() / 1000.0
        return when {
            top.score < index.scoreMin -> Resultat(null, top.score, second, confiance, "score ${top.score} < ${index.scoreMin}", candidats)
            top.score < index.margeMin * second -> Resultat(null, top.score, second, confiance, "ambigu : ${top.score} contre $second", candidats)
            else -> Resultat(top.oeuvre, top.score, second, confiance, "reconnu", candidats)
        }
    }

    private companion object {
        const val DECALAGE_DELTA = 1 shl 17
        const val LIMITE_VOTES = 400
    }
}
