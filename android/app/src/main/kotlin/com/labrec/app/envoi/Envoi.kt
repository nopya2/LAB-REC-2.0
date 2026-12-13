package com.labrec.app.envoi

import android.content.Context
import android.os.Build
import android.util.Log
import androidx.work.BackoffPolicy
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingWorkPolicy
import androidx.work.NetworkType
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import com.labrec.app.BuildConfig
import com.labrec.app.LabRecApp
import com.labrec.app.data.Api
import com.labrec.app.data.ApiException
import com.labrec.app.data.MatchReponse
import com.labrec.app.data.MatchRequete
import com.labrec.app.data.Prefs
import com.labrec.app.data.db.AppDatabase
import com.labrec.app.data.db.CaptureEnAttente
import com.labrec.app.data.db.Historique
import com.labrec.app.data.db.Statut
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import java.time.Instant
import java.util.concurrent.TimeUnit

/** Une fenêtre d'écoute empreintée, prête à envoyer. */
data class Fenetre(
    val lieuId: Int,
    val lieuNom: String,
    val captureLe: Long,
    val dureeSecondes: Double,
    val latitude: Double?,
    val longitude: Double?,
    val algoVersion: Int,
    val hashes: List<Int>,
    val offsets: List<Int>,
)

/** Résultat d'un envoi : la ligne d'historique créée et la réponse du serveur (null = mise en file). */
data class Traite(val historiqueId: Long, val reponse: MatchReponse?)

/**
 * Envoi des empreintes : direct si possible (résultat immédiat à l'écran), sinon mise en
 * file Room et envoi différé par WorkManager dès que le réseau revient. Le serveur est
 * idempotent sur (appareil, capturedAt) : un renvoi ne compte jamais deux fois.
 */
class Envoi(private val context: Context, private val api: Api, private val prefs: Prefs, private val db: AppDatabase) {
    /** true quand le serveur a refusé le jeton : la file attend une reconnexion. */
    val sessionExpiree = MutableStateFlow(false)

    /** Un seul vidage de la file à la fois (service d'écoute ou WorkManager). */
    private val verrouFile = Mutex()
    private val portee = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    suspend fun traiter(f: Fenetre): Traite {
        val hid = db.historique().ajouter(Historique(captureLe = f.captureLe, lieuNom = f.lieuNom, statut = Statut.EN_ATTENTE, nbHashes = f.hashes.size))
        return try {
            val r = api.match(requete(f.lieuId, f.captureLe, f.dureeSecondes, f.latitude, f.longitude, f.algoVersion, f.hashes, f.offsets))
            enregistrerResultat(hid, r)
            // Le réseau est revenu : on vide la file tout de suite, en arrière-plan, sans
            // attendre le délai de nouvelle tentative de WorkManager (30 s, 60 s, 120 s…).
            if (!verrouFile.isLocked && db.captures().compter() > 0) {
                portee.launch {
                    try {
                        viderFile()
                    } catch (e: Exception) {
                        Log.w("LabRec", "Échec du vidage de la file", e)
                    }
                }
            }
            Traite(hid, r)
        } catch (e: ApiException) {
            if (e.definitive) {
                db.historique().maj(hid, Statut.ERREUR, null, null, 0, 0.0, false, e.message)
            } else {
                if (e.code == 401) sessionExpiree.value = true
                mettreEnFile(f, hid, e.message)
            }
            Traite(hid, null)
        }
    }

    private suspend fun mettreEnFile(f: Fenetre, hid: Long, erreur: String?) {
        val dao = db.captures()
        val n = dao.compter()
        if (n >= MAX_FILE) dao.purgerPlusAnciennes(n - MAX_FILE + 1)
        dao.ajouter(
            CaptureEnAttente(
                lieuId = f.lieuId, lieuNom = f.lieuNom, captureLe = f.captureLe, dureeSecondes = f.dureeSecondes,
                latitude = f.latitude, longitude = f.longitude, algoVersion = f.algoVersion,
                empreintes = CaptureEnAttente.encoder(f.hashes, f.offsets), derniereErreur = erreur, historiqueId = hid,
            ),
        )
        db.historique().maj(hid, Statut.EN_ATTENTE, null, null, 0, 0.0, false, erreur)
        planifier(context)
    }

    /** Vide la file. Renvoie false s'il faut réessayer plus tard. */
    suspend fun viderFile(): Boolean = verrouFile.withLock { viderFileVerrouille() }

    private suspend fun viderFileVerrouille(): Boolean {
        val dao = db.captures()
        while (true) {
            val lot = dao.plusAnciennes(20)
            if (lot.isEmpty()) return true
            for (c in lot) {
                val (h, t) = c.hashes()
                try {
                    val r = api.match(requete(c.lieuId, c.captureLe, c.dureeSecondes, c.latitude, c.longitude, c.algoVersion, h, t))
                    dao.supprimer(c.id)
                    if (c.historiqueId != 0L) enregistrerResultat(c.historiqueId, r)
                } catch (e: ApiException) {
                    when {
                        e.definitive -> {
                            dao.supprimer(c.id)
                            if (c.historiqueId != 0L) db.historique().maj(c.historiqueId, Statut.ERREUR, null, null, 0, 0.0, false, e.message)
                        }
                        e.code == 401 -> {
                            sessionExpiree.value = true
                            return false
                        }
                        else -> {
                            dao.echec(c.id, e.message ?: "erreur")
                            return false
                        }
                    }
                }
            }
        }
    }

    private suspend fun enregistrerResultat(hid: Long, r: MatchReponse) {
        sessionExpiree.value = false
        db.historique().maj(
            hid, if (r.reconnu) Statut.RECONNU else Statut.INCONNU,
            r.oeuvre?.titre, r.oeuvre?.artiste, r.score, r.confiance, r.diffusion?.nouvelle == true, r.motif,
        )
    }

    private fun requete(lieuId: Int, captureLe: Long, duree: Double, lat: Double?, lng: Double?, algo: Int, h: List<Int>, t: List<Int>) =
        MatchRequete(
            lieuId = lieuId, appareilId = prefs.appareilId, capturedAt = Instant.ofEpochMilli(captureLe).toString(),
            dureeSecondes = duree, latitude = lat, longitude = lng, algoVersion = algo, hashes = h, offsets = t,
            modele = "${Build.MANUFACTURER} ${Build.MODEL}".take(120), versionAppli = BuildConfig.VERSION_NAME,
        )

    companion object {
        /** ≈ 7 jours d'écoute continue à une fenêtre toutes les 6 s. */
        const val MAX_FILE = 100_000
        private const val TRAVAIL = "envoi-empreintes"

        fun planifier(context: Context) {
            val req = OneTimeWorkRequestBuilder<EnvoiWorker>()
                .setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
                .setBackoffCriteria(BackoffPolicy.EXPONENTIAL, 30, TimeUnit.SECONDS)
                .build()
            WorkManager.getInstance(context).enqueueUniqueWork(TRAVAIL, ExistingWorkPolicy.KEEP, req)
        }
    }
}

/** Envoi différé de la file hors ligne (lancé par WorkManager quand le réseau est là). */
class EnvoiWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result {
        val envoi = (applicationContext as LabRecApp).conteneur.envoi
        return try {
            if (envoi.viderFile()) Result.success() else Result.retry()
        } catch (e: Exception) {
            Log.w("LabRec", "Échec de l'envoi différé", e)
            Result.retry()
        }
    }
}
