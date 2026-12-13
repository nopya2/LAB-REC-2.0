package com.labrec.app.data

import android.content.Context
import androidx.core.content.edit
import com.labrec.app.BuildConfig
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import java.util.UUID

/** Session et réglages de l'appli (SharedPreferences privées). */
class Prefs(context: Context) {
    private val sp = context.getSharedPreferences("labrec", Context.MODE_PRIVATE)

    /** [appareil] : connecté avec le jeton propre du téléphone (enrôlement par code), pas avec un compte agent. */
    data class Session(val token: String?, val nom: String?, val email: String?, val lieuId: Int?, val lieuNom: String?, val appareil: Boolean = false)

    private val _session = MutableStateFlow(lireSession())
    val session: StateFlow<Session> = _session.asStateFlow()

    var serveur: String
        get() = sp.getString("serveur", null) ?: BuildConfig.SERVEUR_PAR_DEFAUT
        set(v) = sp.edit { putString("serveur", v.trimEnd('/')) }

    /** Identifiant stable de ce téléphone, envoyé avec chaque requête (entité Appareil). */
    val appareilId: String
        get() = sp.getString("appareilId", null) ?: UUID.randomUUID().toString().also { sp.edit { putString("appareilId", it) } }

    val token: String? get() = _session.value.token

    /** L'agent a lancé l'écoute et ne l'a pas arrêtée : sert au chien de garde et à la reprise. */
    var ecouteVoulue: Boolean
        get() = sp.getBoolean("ecouteVoulue", false)
        set(v) = sp.edit { putBoolean("ecouteVoulue", v) }

    /** Dernier tour de la boucle d'écoute (epoch ms), écrit à chaque signal de vie. */
    var dernierTour: Long
        get() = sp.getLong("dernierTour", 0)
        set(v) = sp.edit { putLong("dernierTour", v) }

    /** Version (ETag) de l'index allégé du catalogue enregistré sur le téléphone, et date de sa dernière vérification. */
    var versionIndex: String?
        get() = sp.getString("versionIndex", null)
        set(v) = sp.edit { putString("versionIndex", v) }

    var indexVerifieLe: Long
        get() = sp.getLong("indexVerifieLe", 0)
        set(v) = sp.edit { putLong("indexVerifieLe", v) }

    fun connecter(token: String, nom: String?, email: String) {
        sp.edit { putString("token", token).putString("nom", nom).putString("email", email).putBoolean("modeAppareil", false) }
        _session.value = lireSession()
    }

    fun connecterAppareil(token: String, nom: String) {
        sp.edit { putString("token", token).putString("nom", nom).remove("email").putBoolean("modeAppareil", true) }
        _session.value = lireSession()
    }

    /** Jeton renouvelé (même session). */
    fun majJeton(token: String) {
        sp.edit { putString("token", token) }
        _session.value = lireSession()
    }

    /** Dernier code d'enrôlement reçu de la configuration gérée (MDM) et déjà utilisé : pas de second essai. */
    var codeGereUtilise: String?
        get() = sp.getString("codeGereUtilise", null)
        set(v) = sp.edit { putString("codeGereUtilise", v) }

    fun deconnecter() {
        sp.edit { remove("token") }
        _session.value = lireSession()
    }

    fun choisirLieu(id: Int, nom: String) {
        sp.edit { putInt("lieuId", id).putString("lieuNom", nom) }
        _session.value = lireSession()
    }

    fun oublierLieu() {
        sp.edit { remove("lieuId").remove("lieuNom") }
        _session.value = lireSession()
    }

    private fun lireSession() = Session(
        token = sp.getString("token", null),
        nom = sp.getString("nom", null),
        email = sp.getString("email", null),
        lieuId = if (sp.contains("lieuId")) sp.getInt("lieuId", 0) else null,
        lieuNom = sp.getString("lieuNom", null),
        appareil = sp.getBoolean("modeAppareil", false),
    )
}
