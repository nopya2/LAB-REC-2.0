package com.labrec.app.ecoute

import android.Manifest
import android.annotation.SuppressLint
import android.app.Notification
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.Build
import android.os.Looper
import android.os.PowerManager
import android.os.SystemClock
import android.util.Log
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import androidx.lifecycle.LifecycleService
import androidx.lifecycle.lifecycleScope
import com.labrec.app.LabRecApp
import com.labrec.app.MainActivity
import com.labrec.app.R
import com.labrec.app.envoi.Fenetre
import com.labrec.fingerprint.FingerprintConfig
import com.labrec.fingerprint.Fingerprinter
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Semaphore
import kotlinx.coroutines.sync.withPermit
import kotlin.math.log10
import kotlin.math.sqrt

/**
 * Service au premier plan : écoute le micro en continu et, toutes les 6 s, empreinte
 * les 12 dernières secondes (fenêtres chevauchantes) puis envoie les hashes — jamais le son.
 */
class EcouteService : LifecycleService() {
    private val c by lazy { (application as LabRecApp).conteneur }
    private var capture: AudioCapture? = null
    private var boucle: Job? = null
    private var wakeLock: PowerManager.WakeLock? = null
    private var position: Location? = null
    private val envois = Semaphore(2)
    private val ecouteurGps = LocationListener { position = it; c.etat.maj { e -> e.copy(latitude = it.latitude, longitude = it.longitude) } }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        super.onStartCommand(intent, flags, startId)
        if (intent?.action == ACTION_ARRETER) {
            arreter()
            return START_NOT_STICKY
        }
        demarrer()
        return START_STICKY
    }

    @SuppressLint("MissingPermission")
    private fun demarrer() {
        if (boucle != null) return
        val session = c.prefs.session.value
        val lieuId = session.lieuId
        val lieuNom = session.lieuNom ?: "?"
        if (lieuId == null || ContextCompat.checkSelfPermission(this, Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            c.etat.maj { it.copy(erreur = "Lieu non choisi ou micro non autorisé") }
            stopSelf()
            return
        }
        val gps = aPermissionGps()
        val types = ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE or (if (gps) ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION else 0)
        ServiceCompat.startForeground(this, NOTIF_ID, notification(lieuNom, "Démarrage…"), if (Build.VERSION.SDK_INT >= 29) types else 0)

        wakeLock = getSystemService(PowerManager::class.java).newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "labrec:ecoute").apply { acquire() }
        if (gps) demarrerGps()

        val cap = AudioCapture(this, FENETRE_S)
        try {
            cap.demarrer()
        } catch (e: Exception) {
            c.etat.maj { it.copy(actif = false, erreur = e.message, statut = "Erreur micro") }
            arreter()
            return
        }
        capture = cap
        c.etat.maj { it.copy(actif = true, lieuNom = lieuNom, demarreLe = System.currentTimeMillis(), micro = cap.description, erreur = null, statut = "Remplissage du tampon (12 s)…") }

        boucle = lifecycleScope.launch(Dispatchers.Default) {
            val fp = Fingerprinter()
            val n = FENETRE_S * FingerprintConfig.SAMPLE_RATE
            var prochaine = SystemClock.elapsedRealtime() + FENETRE_S * 1000L
            while (isActive) {
                delay((prochaine - SystemClock.elapsedRealtime()).coerceAtLeast(0))
                prochaine += PAS_S * 1000L
                val pcm = cap.derniers(n) ?: continue
                val captureLe = System.currentTimeMillis() - FENETRE_S * 1000L
                val niveau = niveauDb(pcm)
                c.etat.maj { it.copy(niveauDb = niveau, derniereFenetre = captureLe, nbFenetres = it.nbFenetres + 1) }
                if (niveau < SILENCE_DB) {
                    c.etat.maj { it.copy(statut = "Silence — rien à analyser") }
                    continue
                }
                val empreintes = fp.fingerprint(pcm)
                if (empreintes.isEmpty()) continue
                val pos = position
                val fenetre = Fenetre(
                    lieuId, lieuNom, captureLe, FENETRE_S.toDouble(), pos?.latitude, pos?.longitude,
                    FingerprintConfig.ALGO_VERSION, empreintes.map { it.hash }, empreintes.map { it.frame },
                )
                c.etat.maj { it.copy(statut = "Analyse : ${empreintes.size} empreintes envoyées") }
                launch(Dispatchers.IO) {
                    envois.withPermit {
                        val r = c.envoi.traiter(fenetre)
                        when {
                            r == null -> c.etat.maj { it.copy(statut = "Hors ligne : fenêtre mise en file") }
                            r.reconnu -> {
                                c.etat.maj { it.copy(dernierResultat = r, dernierResultatLe = captureLe, nbReconnues = it.nbReconnues + 1, statut = "Reconnu") }
                                majNotification(lieuNom, "${r.oeuvre?.titre} — ${r.oeuvre?.artiste}")
                            }
                            else -> c.etat.maj { it.copy(statut = "Non reconnu (${r.motif})") }
                        }
                    }
                }
            }
        }
    }

    private fun arreter() {
        boucle?.cancel()
        boucle = null
        capture?.arreter()
        capture = null
        runCatching { getSystemService(LocationManager::class.java).removeUpdates(ecouteurGps) }
        wakeLock?.let { if (it.isHeld) it.release() }
        wakeLock = null
        c.etat.maj { it.copy(actif = false, statut = "Arrêté", niveauDb = -90f) }
        ServiceCompat.stopForeground(this, ServiceCompat.STOP_FOREGROUND_REMOVE)
        stopSelf()
    }

    override fun onDestroy() {
        if (boucle != null) arreter()
        super.onDestroy()
    }

    private fun aPermissionGps() =
        ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED ||
            ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED

    @SuppressLint("MissingPermission")
    private fun demarrerGps() {
        val lm = getSystemService(LocationManager::class.java) ?: return
        for (p in listOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER)) {
            if (!runCatching { lm.isProviderEnabled(p) }.getOrDefault(false)) continue
            runCatching {
                lm.getLastKnownLocation(p)?.let { if (position == null || it.time > position!!.time) ecouteurGps.onLocationChanged(it) }
                lm.requestLocationUpdates(p, 60_000L, 0f, ecouteurGps, Looper.getMainLooper())
            }.onFailure { Log.w("LabRec", "GPS $p indisponible", it) }
        }
    }

    private fun notification(lieu: String, texte: String): Notification {
        val ouvrir = PendingIntent.getActivity(this, 0, Intent(this, MainActivity::class.java), PendingIntent.FLAG_IMMUTABLE)
        val stop = PendingIntent.getService(this, 1, Intent(this, EcouteService::class.java).setAction(ACTION_ARRETER), PendingIntent.FLAG_IMMUTABLE)
        return NotificationCompat.Builder(this, LabRecApp.CANAL_ECOUTE)
            .setSmallIcon(R.drawable.ic_notification)
            .setContentTitle("LAB REC écoute — $lieu")
            .setContentText(texte)
            .setOngoing(true)
            .setOnlyAlertOnce(true)
            .setContentIntent(ouvrir)
            .addAction(0, "Arrêter", stop)
            .setForegroundServiceBehavior(NotificationCompat.FOREGROUND_SERVICE_IMMEDIATE)
            .build()
    }

    private fun majNotification(lieu: String, texte: String) {
        runCatching { getSystemService(android.app.NotificationManager::class.java).notify(NOTIF_ID, notification(lieu, texte)) }
    }

    companion object {
        const val FENETRE_S = 12
        const val PAS_S = 6
        private const val SILENCE_DB = -60f
        private const val NOTIF_ID = 42
        private const val ACTION_ARRETER = "com.labrec.app.ARRETER"

        fun demarrer(context: Context) = ContextCompat.startForegroundService(context, Intent(context, EcouteService::class.java))
        fun arreter(context: Context) = context.startService(Intent(context, EcouteService::class.java).setAction(ACTION_ARRETER))

        fun niveauDb(pcm: ShortArray): Float {
            var s = 0.0
            for (v in pcm) s += v.toDouble() * v
            val rms = sqrt(s / pcm.size) / 32768.0
            return (20 * log10(rms + 1e-9)).toFloat()
        }
    }
}
