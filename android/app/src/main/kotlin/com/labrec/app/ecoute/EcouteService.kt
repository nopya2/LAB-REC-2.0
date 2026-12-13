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
import com.labrec.app.data.LieuResume
import com.labrec.app.BuildConfig
import com.labrec.app.data.SignalRequete
import com.labrec.app.envoi.Fenetre
import com.labrec.app.surveillance.AlertesLocales
import com.labrec.app.surveillance.ChienDeGardeWorker
import com.labrec.app.surveillance.SanteAppareil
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
 *
 * Sans réseau, la fenêtre est gardée en file et reconnue tout de suite sur le téléphone avec l'index allégé
 * du catalogue (résultat provisoire, compté localement). Chaque minute, un signal de vie part au serveur
 * avec l'état du téléphone ; le backoffice est alerté en temps réel s'il cesse.
 */
class EcouteService : LifecycleService() {
    private val c by lazy { (application as LabRecApp).conteneur }
    private var capture: AudioCapture? = null
    private var boucle: Job? = null
    private var wakeLock: PowerManager.WakeLock? = null
    private var position: Location? = null
    private val envois = Semaphore(2)
    private var signalVie: Job? = null
    /** Lieu de la session d'écoute ; l'administrateur peut le changer en cours de route (téléphone enrôlé). */
    @Volatile private var lieuCourant: Pair<Int, String>? = null
    private val alertes by lazy { AlertesLocales(this) }
    /** Instants (elapsedRealtime) du dernier son audible et du dernier signal non nul. */
    @Volatile private var dernierSon = 0L
    @Volatile private var dernierNonNul = 0L
    /** Niveaux de la minute en cours, pour le niveau moyen du signal de vie. */
    private val niveauxMinute = ArrayList<Float>()
    /** Jeton de la session qui a lancé l'écoute (la déconnexion l'efface avant le dernier signal). */
    private var jetonSession: String? = null
    private val ecouteurGps = LocationListener { position = it; c.etat.maj { e -> e.copy(latitude = it.latitude, longitude = it.longitude) } }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        super.onStartCommand(intent, flags, startId)
        if (intent?.action == ACTION_ARRETER) {
            // Arrêt voulu par l'agent : le serveur le sait (pas d'alerte) et le chien de garde se tait.
            c.prefs.ecouteVoulue = false
            arreter(volontaire = true)
            return START_NOT_STICKY
        }
        demarrer()
        return START_STICKY
    }

    @SuppressLint("MissingPermission")
    private fun demarrer() {
        if (boucle != null) return
        c.portee.launch { c.gestion.renouvelerSiBesoin() }
        val session = c.prefs.session.value
        val lieuId = session.lieuId
        val lieuNom = session.lieuNom ?: "?"
        if (lieuId == null || ContextCompat.checkSelfPermission(this, Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            c.etat.maj { it.copy(erreur = "Lieu non choisi ou micro non autorisé") }
            stopSelf()
            return
        }
        lieuCourant = lieuId to lieuNom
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
            alertes.definir("micro", "Le micro ne peut pas démarrer : ${e.message ?: "erreur inconnue"}")
            return
        }
        capture = cap
        c.prefs.ecouteVoulue = true
        jetonSession = c.prefs.token
        c.prefs.dernierTour = System.currentTimeMillis()
        ChienDeGardeWorker.annuler(this)
        dernierSon = SystemClock.elapsedRealtime()
        dernierNonNul = dernierSon
        // Index du catalogue à jour pour la reconnaissance hors ligne (304 s'il n'a pas changé).
        c.portee.launch { c.catalogue.synchroniser() }
        signalVie = lifecycleScope.launch(Dispatchers.IO) {
            delay(3_000)
            while (isActive) {
                envoyerSignal(lieuCourant?.first ?: lieuId, ecouteActive = true)
                delay(SIGNAL_MS)
            }
        }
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
                surveillerNiveau(niveau)
                if (niveau < SILENCE_DB) {
                    c.etat.maj { it.copy(statut = "Silence — rien à analyser") }
                    continue
                }
                val empreintes = fp.fingerprint(pcm)
                if (empreintes.isEmpty()) continue
                val pos = position
                val (lieuId, lieuNom) = lieuCourant ?: (lieuId to lieuNom)
                val fenetre = Fenetre(
                    lieuId, lieuNom, captureLe, FENETRE_S.toDouble(), pos?.latitude, pos?.longitude,
                    FingerprintConfig.ALGO_VERSION, empreintes.map { it.hash }, empreintes.map { it.frame },
                )
                c.etat.maj { it.copy(statut = "Analyse : ${empreintes.size} empreintes envoyées") }
                launch(Dispatchers.IO) {
                    envois.withPermit {
                        val t = c.envoi.traiter(fenetre)
                        val r = t.reponse
                        when {
                            r == null -> reconnaitreHorsLigne(fenetre, t.historiqueId)
                            r.reconnu -> {
                                c.etat.maj { it.copy(dernierResultat = r, dernierResultatLe = captureLe, nbReconnues = it.nbReconnues + 1, statut = "Reconnu") }
                                majNotification(lieuNom, "${r.oeuvre?.titre} — ${r.oeuvre?.artiste}")
                                r.oeuvre?.let { o ->
                                    runCatching { c.catalogue.compter(lieuId, o.id, o.titre, o.artiste, captureLe, fenetre.dureeSecondes, horsLigne = false) }
                                }
                            }
                            else -> c.etat.maj { it.copy(statut = "Non reconnu (${r.motif})") }
                        }
                    }
                }
            }
        }
    }

    /** Réseau ou serveur absent : reconnaissance provisoire avec l'index embarqué, comptée sur le téléphone. */
    private suspend fun reconnaitreHorsLigne(f: Fenetre, historiqueId: Long) {
        val r = runCatching { c.catalogue.reconnaitre(f.hashes, f.offsets) }.getOrNull()
        when {
            r == null -> c.etat.maj { it.copy(statut = "Hors ligne : fenêtre mise en file (pas encore de catalogue sur le téléphone)") }
            r.reconnu -> {
                val o = r.oeuvre!!
                val libelle = "${o.titre} — ${o.artiste}"
                c.db.historique().majLocal(historiqueId, libelle)
                c.catalogue.compter(f.lieuId, o.id, o.titre, o.artiste, f.captureLe, f.dureeSecondes, horsLigne = true)
                c.etat.maj { it.copy(dernierLocal = libelle, dernierLocalLe = f.captureLe, nbReconnuesLocal = it.nbReconnuesLocal + 1, statut = "Hors ligne : reconnu sur le téléphone, envoi au retour du réseau") }
                majNotification(f.lieuNom, "$libelle (hors ligne)")
            }
            else -> c.etat.maj { it.copy(statut = "Hors ligne : fenêtre mise en file (${r.motif})") }
        }
    }

    /** Silence prolongé et micro muet (zéros numériques : micro pris par une autre appli ou coupé). */
    private fun surveillerNiveau(niveau: Float) {
        val maintenant = SystemClock.elapsedRealtime()
        synchronized(niveauxMinute) { niveauxMinute += niveau }
        if (niveau >= SILENCE_DB) dernierSon = maintenant
        if (niveau > NUL_DB) dernierNonNul = maintenant
        val muet = maintenant - dernierNonNul > MICRO_MUET_MS
        val change = alertes.definir(
            AlertesLocales.MICRO_MUET,
            if (muet) "Le micro ne renvoie plus aucun son : il est peut-être utilisé par une autre appli ou désactivé." else null,
        ) or alertes.definir(
            AlertesLocales.SILENCE,
            if (!muet && maintenant - dernierSon > SILENCE_ALERTE_MS) "Silence depuis plus de ${SILENCE_ALERTE_MS / 60_000} min : musique coupée, lieu fermé ou micro obstrué ?" else null,
        )
        if (change) c.etat.maj { it.copy(alerte = alertes.texte()) }
    }

    private suspend fun envoyerSignal(lieuId: Int, ecouteActive: Boolean) {
        val sante = SanteAppareil.lire(this)
        if (ecouteActive) {
            c.prefs.dernierTour = System.currentTimeMillis()
            val t = sante.temperatureC
            val b = sante.batteriePct
            var change = alertes.definir(
                AlertesLocales.SURCHAUFFE,
                if (t != null && t >= SURCHAUFFE_C) "Le téléphone chauffe (%.0f °C) : sortez-le du soleil ou d'un boîtier fermé.".format(t) else null,
            )
            change = alertes.definir(
                AlertesLocales.BATTERIE,
                if (b != null && b <= BATTERIE_FAIBLE && sante.enCharge == false) "Batterie à $b % et pas en charge : branchez le chargeur." else null,
            ) or change
            if (change) c.etat.maj { it.copy(alerte = alertes.texte()) }
        }
        val niveaux = synchronized(niveauxMinute) { niveauxMinute.toList().also { niveauxMinute.clear() } }
        val pos = position
        val s = SignalRequete(
            appareilId = c.prefs.appareilId,
            ecouteActive = ecouteActive,
            lieuId = lieuId,
            batteriePct = sante.batteriePct,
            enCharge = sante.enCharge,
            temperatureC = sante.temperatureC,
            reseau = sante.reseau,
            fileAttente = runCatching { c.db.captures().compter() }.getOrNull(),
            niveauDb = c.etat.etat.value.niveauDb.toDouble().takeIf { ecouteActive && it > -150 },
            niveauMoyenDb = niveaux.filter { it > -150 }.takeIf { it.isNotEmpty() }?.average(),
            alerte = if (ecouteActive) alertes.texte() else null,
            latitude = pos?.latitude,
            longitude = pos?.longitude,
            modele = "${Build.MANUFACTURER} ${Build.MODEL}".take(120),
            versionAppli = BuildConfig.VERSION_NAME,
        )
        // Hors ligne, le signal est perdu : c'est voulu, le serveur doit justement voir l'absence de contact.
        runCatching { c.api.signal(s, jetonSession) }
            .onSuccess { r -> suivreAffectation(r.lieu) }
            .onFailure { Log.d("LabRec", "Signal de vie non envoyé : ${it.message}") }
    }

    /**
     * Téléphone enrôlé déplacé par l'administrateur : la réponse au signal donne le lieu affecté, les fenêtres
     * suivantes partent pour lui (celles déjà en file pour l'ancien lieu seront refusées par le serveur).
     */
    private fun suivreAffectation(lieu: LieuResume?) {
        val session = c.prefs.session.value
        if (!session.appareil || lieu == null || lieu.id == session.lieuId) return
        c.prefs.choisirLieu(lieu.id, lieu.nom)
        if (boucle != null) {
            lieuCourant = lieu.id to lieu.nom
            c.etat.maj { it.copy(lieuNom = lieu.nom) }
            majNotification(lieu.nom, "Lieu changé par l'administrateur")
        }
    }

    private fun arreter(volontaire: Boolean = false) {
        val lieuId = c.prefs.session.value.lieuId
        signalVie?.cancel()
        signalVie = null
        if (volontaire && boucle != null && lieuId != null) {
            // Dernier signal « écoute arrêtée » : le backoffice ne prendra pas cet arrêt pour une panne.
            c.portee.launch { envoyerSignal(lieuId, ecouteActive = false) }
        }
        alertes.toutLever()
        boucle?.cancel()
        boucle = null
        capture?.arreter()
        capture = null
        runCatching { getSystemService(LocationManager::class.java).removeUpdates(ecouteurGps) }
        wakeLock?.let { if (it.isHeld) it.release() }
        wakeLock = null
        c.etat.maj { it.copy(actif = false, statut = "Arrêté", niveauDb = -90f, alerte = null) }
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
        /** En dessous, le signal est numériquement nul (le plancher de niveauDb est −180 dB). */
        private const val NUL_DB = -120f
        private const val SIGNAL_MS = 60_000L
        private const val MICRO_MUET_MS = 60_000L
        private const val SILENCE_ALERTE_MS = 15 * 60_000L
        private const val SURCHAUFFE_C = 45.0
        private const val BATTERIE_FAIBLE = 15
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
