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

    data class Session(val token: String?, val nom: String?, val email: String?, val lieuId: Int?, val lieuNom: String?)

    private val _session = MutableStateFlow(lireSession())
    val session: StateFlow<Session> = _session.asStateFlow()

    var serveur: String
        get() = sp.getString("serveur", null) ?: BuildConfig.SERVEUR_PAR_DEFAUT
        set(v) = sp.edit { putString("serveur", v.trimEnd('/')) }

    /** Identifiant stable de ce téléphone, envoyé avec chaque requête (entité Appareil). */
    val appareilId: String
        get() = sp.getString("appareilId", null) ?: UUID.randomUUID().toString().also { sp.edit { putString("appareilId", it) } }

    val token: String? get() = _session.value.token

    fun connecter(token: String, nom: String?, email: String) {
        sp.edit { putString("token", token).putString("nom", nom).putString("email", email) }
        _session.value = lireSession()
    }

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
    )
}
