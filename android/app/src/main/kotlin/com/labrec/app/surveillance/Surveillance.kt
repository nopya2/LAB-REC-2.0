package com.labrec.app.surveillance

import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.net.ConnectivityManager
import android.net.NetworkCapabilities
import android.os.BatteryManager
import androidx.core.app.NotificationCompat
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import com.labrec.app.LabRecApp
import com.labrec.app.MainActivity
import com.labrec.app.R
import java.util.concurrent.TimeUnit

/** État matériel du téléphone, joint au signal de vie. */
data class Sante(val batteriePct: Int?, val enCharge: Boolean?, val temperatureC: Double?, val reseau: String)

object SanteAppareil {
    fun lire(context: Context): Sante {
        // Diffusion « collante » : lue sans récepteur enregistré.
        val b = context.registerReceiver(null, IntentFilter(Intent.ACTION_BATTERY_CHANGED))
        val niveau = b?.getIntExtra(BatteryManager.EXTRA_LEVEL, -1) ?: -1
        val echelle = b?.getIntExtra(BatteryManager.EXTRA_SCALE, -1) ?: -1
        val statut = b?.getIntExtra(BatteryManager.EXTRA_STATUS, -1) ?: -1
        val temp = b?.getIntExtra(BatteryManager.EXTRA_TEMPERATURE, Int.MIN_VALUE) ?: Int.MIN_VALUE
        return Sante(
            batteriePct = if (niveau >= 0 && echelle > 0) niveau * 100 / echelle else null,
            enCharge = if (statut < 0) null else statut == BatteryManager.BATTERY_STATUS_CHARGING || statut == BatteryManager.BATTERY_STATUS_FULL,
            temperatureC = if (temp == Int.MIN_VALUE) null else temp / 10.0,
            reseau = reseau(context),
        )
    }

    /** wifi, mobile, ethernet ou aucun. */
    fun reseau(context: Context): String {
        val cm = context.getSystemService(ConnectivityManager::class.java) ?: return "aucun"
        val caps = cm.getNetworkCapabilities(cm.activeNetwork) ?: return "aucun"
        return when {
            caps.hasTransport(NetworkCapabilities.TRANSPORT_WIFI) -> "wifi"
            caps.hasTransport(NetworkCapabilities.TRANSPORT_CELLULAR) -> "mobile"
            caps.hasTransport(NetworkCapabilities.TRANSPORT_ETHERNET) -> "ethernet"
            else -> "autre"
        }
    }
}

/**
 * Problèmes détectés par le téléphone lui-même pendant l'écoute. Chacun est signalé à l'agent sur place
 * (notification sonore) et au backoffice (texte joint au signal de vie) ; il disparaît quand la cause cesse.
 */
class AlertesLocales(private val context: Context) {
    private val actives = LinkedHashMap<String, String>()

    /** Active ou lève l'alerte [cle]. Renvoie true si l'ensemble a changé. */
    @Synchronized
    fun definir(cle: String, message: String?): Boolean {
        val avant = actives[cle]
        if (message == avant) return false
        if (message == null) actives.remove(cle) else actives[cle] = message
        if (message != null && avant == null) notifier(cle, message) else if (message == null) annuler(cle)
        return true
    }

    /** Texte transmis au serveur (null = tout va bien). */
    @Synchronized
    fun texte(): String? = actives.values.takeIf { it.isNotEmpty() }?.joinToString(" · ")?.take(255)

    @Synchronized
    fun toutLever() {
        actives.keys.toList().forEach { annuler(it) }
        actives.clear()
    }

    private fun notifier(cle: String, message: String) {
        val ouvrir = PendingIntent.getActivity(context, 0, Intent(context, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE)
        val n = NotificationCompat.Builder(context, LabRecApp.CANAL_ALERTES)
            .setSmallIcon(R.drawable.ic_notification)
            .setContentTitle("LAB REC — problème d'écoute")
            .setContentText(message)
            .setStyle(NotificationCompat.BigTextStyle().bigText(message))
            .setPriority(NotificationCompat.PRIORITY_HIGH)
            .setCategory(NotificationCompat.CATEGORY_ALARM)
            .setContentIntent(ouvrir)
            .setAutoCancel(true)
            .build()
        runCatching { context.getSystemService(NotificationManager::class.java).notify(idNotif(cle), n) }
    }

    private fun annuler(cle: String) {
        runCatching { context.getSystemService(NotificationManager::class.java).cancel(idNotif(cle)) }
    }

    private fun idNotif(cle: String) = 1000 + (cle.hashCode() and 0xFFF)

    companion object {
        const val SILENCE = "silence"
        const val MICRO_MUET = "micro-muet"
        const val SURCHAUFFE = "surchauffe"
        const val BATTERIE = "batterie"
    }
}

/**
 * Chien de garde : l'agent a lancé l'écoute mais la boucle ne tourne plus (appli tuée par le système,
 * redémarrage du téléphone…). WorkManager ne descend pas sous 15 min ; le backoffice, lui, est prévenu
 * par le serveur dès l'absence de signal de vie.
 */
class ChienDeGardeWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result {
        val c = (applicationContext as LabRecApp).conteneur
        val silence = System.currentTimeMillis() - c.prefs.dernierTour
        if (c.prefs.ecouteVoulue && c.prefs.token != null && !c.etat.etat.value.actif && silence > DELAI_MS) {
            val ouvrir = PendingIntent.getActivity(applicationContext, 0, Intent(applicationContext, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE)
            val n = NotificationCompat.Builder(applicationContext, LabRecApp.CANAL_ALERTES)
                .setSmallIcon(R.drawable.ic_notification)
                .setContentTitle("LAB REC n'écoute plus")
                .setContentText("L'écoute s'est arrêtée sans action de votre part. Touchez pour la relancer.")
                .setPriority(NotificationCompat.PRIORITY_HIGH)
                .setCategory(NotificationCompat.CATEGORY_ALARM)
                .setContentIntent(ouvrir)
                .setAutoCancel(true)
                .build()
            runCatching { applicationContext.getSystemService(NotificationManager::class.java).notify(NOTIF_ID, n) }
        }
        return Result.success()
    }

    companion object {
        private const val DELAI_MS = 3 * 60_000L
        private const val NOTIF_ID = 77
        private const val TRAVAIL = "chien-de-garde"

        fun planifier(context: Context) {
            val req = PeriodicWorkRequestBuilder<ChienDeGardeWorker>(15, TimeUnit.MINUTES).build()
            WorkManager.getInstance(context).enqueueUniquePeriodicWork(TRAVAIL, ExistingPeriodicWorkPolicy.KEEP, req)
        }

        fun annuler(context: Context) {
            runCatching { context.getSystemService(NotificationManager::class.java).cancel(NOTIF_ID) }
        }
    }
}
