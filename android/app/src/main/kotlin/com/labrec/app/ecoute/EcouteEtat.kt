package com.labrec.app.ecoute

import com.labrec.app.data.MatchReponse
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update

/** État de l'écoute, partagé entre le service et l'écran. */
class EcouteEtat {
    data class Etat(
        val actif: Boolean = false,
        val lieuNom: String? = null,
        val demarreLe: Long? = null,
        val micro: String? = null,
        val niveauDb: Float = -90f,
        val nbFenetres: Int = 0,
        val nbReconnues: Int = 0,
        val derniereFenetre: Long? = null,
        val dernierResultat: MatchReponse? = null,
        val dernierResultatLe: Long? = null,
        val statut: String = "Arrêté",
        val latitude: Double? = null,
        val longitude: Double? = null,
        val erreur: String? = null,
        /** Dernier titre reconnu par le téléphone seul (réseau absent), en attendant la confirmation du serveur. */
        val dernierLocal: String? = null,
        val dernierLocalLe: Long? = null,
        val nbReconnuesLocal: Int = 0,
        /** Problèmes en cours détectés par le téléphone (silence, micro muet, surchauffe…). */
        val alerte: String? = null,
    )

    private val _etat = MutableStateFlow(Etat())
    val etat: StateFlow<Etat> = _etat.asStateFlow()

    fun maj(f: (Etat) -> Etat) = _etat.update(f)
}
