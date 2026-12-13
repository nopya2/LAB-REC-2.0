package com.labrec.fingerprint

/**
 * Comptage des diffusions sur le téléphone, avec les règles du serveur (DiffusionCounter) :
 *
 *  1. une détection rejoint une diffusion du même titre au même lieu si elle la chevauche
 *     ou en est séparée de moins de [ecartMaxSecondes] ;
 *  2. sauf si la diffusion étendue dépasserait la durée du titre + [toleranceSecondes] : titre rejoué, nouvelle diffusion ;
 *  3. une détection tardive qui comble le trou entre deux diffusions les fusionne (si la règle 2 le permet).
 *
 * Logique pure : l'appelant fournit les diffusions voisines (même lieu, même titre, qui chevauchent
 * [debut − ecartMax, fin + ecartMax]) et applique le résultat à son stockage. Les instants sont en secondes epoch.
 */
class CompteurLocal(private val ecartMaxSecondes: Int, private val toleranceSecondes: Int) {

    data class Diffusion(val id: Long, val debut: Long, val fin: Long, val nbDetections: Int)

    /** [cible] à enregistrer (id 0 = nouvelle), [absorbees] à supprimer car fusionnées dans la cible. */
    data class Resultat(val cible: Diffusion, val nouvelle: Boolean, val absorbees: List<Long> = emptyList())

    /** Fenêtre de recherche des voisines pour une détection [debut, fin]. */
    fun fenetreVoisines(debut: Long, fin: Long): LongRange = (debut - ecartMaxSecondes)..(fin + ecartMaxSecondes)

    fun enregistrer(voisines: List<Diffusion>, dureeTitreSecondes: Int, debut: Long, fin: Long): Resultat {
        val compatibles = voisines.filter { tientDansLaDuree(dureeTitreSecondes, minOf(it.debut, debut), maxOf(it.fin, fin)) }
        if (compatibles.isEmpty()) {
            return Resultat(Diffusion(0, debut, fin, 1), nouvelle = true)
        }

        // La plus proche : chevauchement maximal, puis écart minimal.
        val tries = compatibles.sortedBy { distance(it, debut, fin) }
        var cible = tries[0].let { it.copy(debut = minOf(it.debut, debut), fin = maxOf(it.fin, fin), nbDetections = it.nbDetections + 1) }

        val absorbees = ArrayList<Long>()
        for (autre in tries.drop(1)) {
            val ecart = maxOf(cible.debut, autre.debut) - minOf(cible.fin, autre.fin)
            if (ecart <= ecartMaxSecondes && tientDansLaDuree(dureeTitreSecondes, minOf(cible.debut, autre.debut), maxOf(cible.fin, autre.fin))) {
                cible = cible.copy(debut = minOf(cible.debut, autre.debut), fin = maxOf(cible.fin, autre.fin), nbDetections = cible.nbDetections + autre.nbDetections)
                absorbees += autre.id
            }
        }
        return Resultat(cible, nouvelle = false, absorbees = absorbees)
    }

    private fun tientDansLaDuree(duree: Int, debut: Long, fin: Long): Boolean =
        duree <= 0 || fin - debut <= duree + toleranceSecondes

    /** Négatif = chevauchement ; positif = écart en secondes. */
    private fun distance(d: Diffusion, debut: Long, fin: Long): Long = -(minOf(d.fin, fin) - maxOf(d.debut, debut))
}
