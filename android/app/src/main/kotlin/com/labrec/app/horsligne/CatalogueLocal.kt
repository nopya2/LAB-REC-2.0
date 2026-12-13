package com.labrec.app.horsligne

import android.content.Context
import android.util.Log
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import com.labrec.app.LabRecApp
import com.labrec.app.data.Api
import com.labrec.app.data.ApiException
import com.labrec.app.data.Prefs
import com.labrec.app.data.db.AppDatabase
import com.labrec.app.data.db.DiffusionLocale
import com.labrec.fingerprint.CompteurLocal
import com.labrec.fingerprint.FingerprintConfig
import com.labrec.fingerprint.FingerprintHash
import com.labrec.fingerprint.IndexLocal
import com.labrec.fingerprint.ReconnaisseurLocal
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import java.io.File
import java.util.concurrent.TimeUnit

/**
 * Catalogue embarqué pour compter hors ligne : index allégé téléchargé depuis le serveur (gardé dans le
 * stockage privé de l'appli), reconnaissance locale et comptage local des diffusions.
 *
 * Le serveur reste la référence : toutes les fenêtres partent quand même dans la file d'envoi et sont
 * recomptées à partir de l'index complet au retour du réseau.
 */
class CatalogueLocal(private val context: Context, private val api: Api, private val prefs: Prefs, private val db: AppDatabase) {

    data class Info(val version: String?, val nbOeuvres: Int, val nbEntrees: Int, val verifieLe: Long, val erreur: String? = null)

    private val fichier = File(context.filesDir, "index-local.bin")
    private val verrou = Mutex()
    private val verrouComptage = Mutex()
    @Volatile private var index: IndexLocal? = null
    @Volatile private var reconnaisseur: ReconnaisseurLocal? = null

    private val _info = MutableStateFlow(Info(prefs.versionIndex, 0, 0, prefs.indexVerifieLe))
    val info: StateFlow<Info> = _info.asStateFlow()

    /** Charge l'index enregistré (au premier besoin). null si aucun index n'a encore été téléchargé. */
    suspend fun charger(): IndexLocal? = index ?: verrou.withLock {
        index ?: withContext(Dispatchers.IO) {
            if (!fichier.exists()) return@withContext null
            runCatching { installer(IndexLocal.lire(fichier.readBytes())) }
                .onFailure { Log.w("LabRec", "Index local illisible, il sera retéléchargé", it); fichier.delete(); prefs.versionIndex = null }
                .getOrNull()
        }
    }

    /** Vérifie auprès du serveur que l'index est à jour (304 sinon nouveau fichier). Renvoie false en cas d'échec. */
    suspend fun synchroniser(): Boolean = verrou.withLock {
        withContext(Dispatchers.IO) {
            if (prefs.token == null) return@withContext false
            try {
                val versionLocale = if (fichier.exists()) prefs.versionIndex else null
                val r = api.indexLocal(versionLocale)
                val octets = r.octets
                if (octets != null) {
                    val nouvel = IndexLocal.lire(octets) // valide avant d'écraser l'ancien
                    require(nouvel.algoVersion == FingerprintConfig.ALGO_VERSION) { "Index pour l'algorithme v${nouvel.algoVersion}, l'appli calcule la v${FingerprintConfig.ALGO_VERSION}" }
                    val tmp = File(context.filesDir, "index-local.tmp")
                    tmp.writeBytes(octets)
                    if (!tmp.renameTo(fichier)) {
                        fichier.delete()
                        tmp.renameTo(fichier)
                    }
                    prefs.versionIndex = r.version
                    installer(nouvel)
                } else if (index == null && fichier.exists()) {
                    runCatching { installer(IndexLocal.lire(fichier.readBytes())) }
                }
                prefs.indexVerifieLe = System.currentTimeMillis()
                _info.value = _info.value.copy(version = prefs.versionIndex, verifieLe = prefs.indexVerifieLe, erreur = null)
                true
            } catch (e: Exception) {
                Log.w("LabRec", "Synchronisation de l'index local impossible", e)
                _info.value = _info.value.copy(erreur = (e as? ApiException)?.message ?: e.message)
                false
            }
        }
    }

    private fun installer(i: IndexLocal): IndexLocal {
        index = i
        reconnaisseur = ReconnaisseurLocal(i)
        _info.value = Info(prefs.versionIndex, i.oeuvres.size, i.nbEntrees, prefs.indexVerifieLe)
        return i
    }

    /** Reconnaissance provisoire d'une fenêtre, sans réseau. null si aucun index n'est disponible. */
    suspend fun reconnaitre(hashes: List<Int>, trames: List<Int>): ReconnaisseurLocal.Resultat? {
        charger() ?: return null
        val r = reconnaisseur ?: return null
        return withContext(Dispatchers.Default) { r.reconnaitre(hashes.indices.map { FingerprintHash(hashes[it], trames[it]) }) }
    }

    /**
     * Compte une détection (serveur ou locale) dans les diffusions du téléphone. [dureeTitre] en secondes, 0 si inconnue :
     * prise dans l'index local quand il connaît l'œuvre.
     */
    suspend fun compter(lieuId: Int, oeuvreId: Int, titre: String, artiste: String, captureLe: Long, dureeCapture: Double, horsLigne: Boolean): Boolean {
        val i = charger()
        val compteur = CompteurLocal(i?.ecartMaxSecondes ?: ECART_PAR_DEFAUT, i?.toleranceSecondes ?: TOLERANCE_PAR_DEFAUT)
        val duree = i?.oeuvres?.firstOrNull { it.id == oeuvreId }?.dureeSecondes ?: 0
        val debut = captureLe / 1000
        val fin = debut + Math.round(dureeCapture)
        val dao = db.diffusionsLocales()
        return verrouComptage.withLock {
            val fen = compteur.fenetreVoisines(debut, fin)
            val voisines = dao.voisines(lieuId, oeuvreId, fen.first, fen.last)
            val r = compteur.enregistrer(voisines.map { CompteurLocal.Diffusion(it.id, it.debut, it.fin, it.nbDetections) }, duree, debut, fin)
            if (r.nouvelle) {
                dao.ajouter(DiffusionLocale(lieuId = lieuId, oeuvreId = oeuvreId, titre = titre, artiste = artiste, debut = r.cible.debut, fin = r.cible.fin, nbDetections = 1, horsLigne = horsLigne))
            } else {
                val ontHorsLigne = horsLigne || voisines.any { it.id in r.absorbees && it.horsLigne }
                dao.etendre(r.cible.id, r.cible.debut, r.cible.fin, r.cible.nbDetections, ontHorsLigne)
                if (r.absorbees.isNotEmpty()) dao.supprimer(r.absorbees)
            }
            // Le téléphone ne garde que 30 jours de comptage local.
            dao.purger(System.currentTimeMillis() / 1000 - 30 * 86_400L)
            r.nouvelle
        }
    }

    companion object {
        private const val ECART_PAR_DEFAUT = 45
        private const val TOLERANCE_PAR_DEFAUT = 30
        private const val TRAVAIL = "sync-index-local"

        /** Vérifie l'index toutes les 6 h quand le réseau est là (en plus de la connexion et du démarrage de l'écoute). */
        fun planifier(context: Context) {
            val req = PeriodicWorkRequestBuilder<SyncIndexWorker>(6, TimeUnit.HOURS)
                .setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build())
                .build()
            WorkManager.getInstance(context).enqueueUniquePeriodicWork(TRAVAIL, ExistingPeriodicWorkPolicy.KEEP, req)
        }
    }
}

class SyncIndexWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result {
        val c = (applicationContext as LabRecApp).conteneur
        // Passage toutes les 6 h : on en profite pour renouveler le jeton du téléphone avant son expiration.
        c.gestion.renouvelerSiBesoin()
        return if (c.catalogue.synchroniser()) Result.success() else Result.retry()
    }
}
