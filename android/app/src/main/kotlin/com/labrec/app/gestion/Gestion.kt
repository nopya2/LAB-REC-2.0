package com.labrec.app.gestion

import android.app.Activity
import android.app.admin.DevicePolicyManager
import android.content.BroadcastReceiver
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.RestrictionsManager
import android.content.pm.PackageManager
import android.os.Build
import android.util.Base64
import android.util.Log
import androidx.core.content.ContextCompat
import com.labrec.app.BuildConfig
import com.labrec.app.Conteneur
import com.labrec.app.data.ApiException
import com.labrec.app.envoi.Envoi
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import org.json.JSONObject

/**
 * Configuration poussée par le MDM (Android Enterprise « managed configurations », voir res/xml/app_restrictions.xml).
 * Toutes les clés sont facultatives : sans MDM, l'appli fonctionne comme avant.
 */
data class ConfigurationGeree(
    /** Adresse du serveur, imposée (champ verrouillé à la connexion). */
    val serveur: String? = null,
    /** Code d'enrôlement : le téléphone s'enrôle seul, sans saisie. */
    val codeEnrolement: String? = null,
    /** Appli d'accueil (HOME) et écran épinglé si le MDM l'autorise (lock task) ; pas de déconnexion. */
    val modeKiosque: Boolean = false,
    /** L'écoute démarre seule dès que l'appli s'ouvre (lieu choisi et micro autorisé). */
    val demarrageAuto: Boolean = false,
) {
    val geree: Boolean get() = serveur != null || codeEnrolement != null || modeKiosque || demarrageAuto
}

/** Enrôlement, renouvellement du jeton du téléphone, configuration gérée et mode kiosque. */
class Gestion(private val context: Context, private val c: Conteneur) {
    private val _config = MutableStateFlow(lire())
    val config: StateFlow<ConfigurationGeree> = _config.asStateFlow()

    /** Dernière erreur d'enrôlement automatique (affichée sur l'écran de connexion). */
    val erreurEnrolement = MutableStateFlow<String?>(null)

    private fun lire(): ConfigurationGeree {
        val r = runCatching { context.getSystemService(RestrictionsManager::class.java)?.applicationRestrictions }.getOrNull() ?: return ConfigurationGeree()
        fun texte(cle: String) = r.getString(cle)?.trim()?.takeIf { it.isNotEmpty() }
        return ConfigurationGeree(
            serveur = texte("serveur")?.trimEnd('/')?.takeIf { it.startsWith("http") },
            codeEnrolement = texte("codeEnrolement"),
            modeKiosque = r.getBoolean("modeKiosque", false),
            demarrageAuto = r.getBoolean("demarrageAuto", false),
        )
    }

    /** À appeler au démarrage de l'appli : applique la configuration et suit ses changements. */
    fun demarrer() {
        appliquer()
        ContextCompat.registerReceiver(
            context,
            object : BroadcastReceiver() {
                override fun onReceive(ctx: Context, intent: Intent) {
                    _config.value = lire()
                    appliquer()
                }
            },
            IntentFilter(Intent.ACTION_APPLICATION_RESTRICTIONS_CHANGED),
            ContextCompat.RECEIVER_NOT_EXPORTED,
        )
    }

    private fun appliquer() {
        val cfg = _config.value
        cfg.serveur?.let { if (c.prefs.serveur != it) c.prefs.serveur = it }
        activerAccueil(cfg.modeKiosque)
        val code = cfg.codeEnrolement
        if (code != null && code != c.prefs.codeGereUtilise) {
            c.portee.launch { enroler(c.prefs.serveur, code, gere = true) }
        }
    }

    /**
     * Échange un code contre le jeton propre du téléphone et affecte le lieu prévu par le code.
     * Lève ApiException (message lisible) en cas d'échec, sauf en mode géré où l'erreur est mémorisée.
     */
    suspend fun enroler(serveur: String, code: String, gere: Boolean = false) {
        try {
            val r = c.api.enroler(serveur, code, c.prefs.appareilId, "${Build.MANUFACTURER} ${Build.MODEL}".take(120), BuildConfig.VERSION_NAME)
            c.prefs.serveur = serveur
            c.prefs.connecterAppareil(r.token, r.appareil.nom)
            r.appareil.lieu?.let { c.prefs.choisirLieu(it.id, it.nom) }
            if (gere) c.prefs.codeGereUtilise = code
            c.envoi.sessionExpiree.value = false
            erreurEnrolement.value = null
            Envoi.planifier(context)
            c.portee.launch { c.catalogue.synchroniser() }
        } catch (e: ApiException) {
            Log.w("LabRec", "Enrôlement impossible", e)
            // Code refusé (déjà utilisé, expiré) : inutile de réessayer à chaque démarrage.
            if (gere && e.definitive) c.prefs.codeGereUtilise = code
            erreurEnrolement.value = e.message
            if (!gere) throw e
        }
    }

    /** Renouvelle le jeton d'un téléphone enrôlé quand il expire dans moins de 15 jours. */
    suspend fun renouvelerSiBesoin() {
        val s = c.prefs.session.value
        val jeton = s.token ?: return
        if (!s.appareil) return
        val exp = expiration(jeton) ?: return
        if (exp - System.currentTimeMillis() / 1000 > RENOUVELER_AVANT_S) return
        runCatching { c.api.renouvelerJeton() }
            .onSuccess { c.prefs.majJeton(it.token) }
            .onFailure { Log.w("LabRec", "Renouvellement du jeton impossible", it) }
    }

    /** Alias HOME (activity-alias désactivé par défaut) : l'appli devient l'écran d'accueil du téléphone en kiosque. */
    private fun activerAccueil(actif: Boolean) {
        val alias = ComponentName(context, "com.labrec.app.AccueilKiosque")
        val voulu = if (actif) PackageManager.COMPONENT_ENABLED_STATE_ENABLED else PackageManager.COMPONENT_ENABLED_STATE_DISABLED
        val pm = context.packageManager
        if (pm.getComponentEnabledSetting(alias) != voulu) {
            runCatching { pm.setComponentEnabledSetting(alias, voulu, PackageManager.DONT_KILL_APP) }
        }
    }

    /** Épingle l'écran si le MDM a autorisé l'appli en « lock task » (sinon Android demanderait confirmation). */
    fun epinglerSiPermis(activite: Activity) {
        if (!_config.value.modeKiosque) return
        val dpm = activite.getSystemService(DevicePolicyManager::class.java) ?: return
        val am = activite.getSystemService(android.app.ActivityManager::class.java)
        val dejaEpingle = am?.lockTaskModeState != android.app.ActivityManager.LOCK_TASK_MODE_NONE
        if (dpm.isLockTaskPermitted(activite.packageName) && !dejaEpingle) {
            runCatching { activite.startLockTask() }
        }
    }

    companion object {
        private const val RENOUVELER_AVANT_S = 15 * 86_400L

        /** Date d'expiration (epoch s) lue dans le jeton JWT, sans vérifier la signature (c'est le serveur qui vérifie). */
        fun expiration(jwt: String): Long? = runCatching {
            val partie = jwt.split('.')[1]
            JSONObject(String(Base64.decode(partie, Base64.URL_SAFE or Base64.NO_PADDING or Base64.NO_WRAP))).getLong("exp")
        }.getOrNull()
    }
}
