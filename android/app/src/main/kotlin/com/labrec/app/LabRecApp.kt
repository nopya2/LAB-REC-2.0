package com.labrec.app

import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager
import com.labrec.app.data.Api
import com.labrec.app.data.Prefs
import com.labrec.app.data.db.AppDatabase
import com.labrec.app.ecoute.EcouteEtat
import com.labrec.app.envoi.Envoi
import com.labrec.app.gestion.Gestion
import com.labrec.app.horsligne.CatalogueLocal
import com.labrec.app.surveillance.ChienDeGardeWorker
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob

/** Dépendances de l'appli (injection manuelle, suffisante pour le prototype). */
class Conteneur(app: Application) {
    val prefs = Prefs(app)
    val api = Api(prefs)
    val db = AppDatabase.creer(app)
    val envoi = Envoi(app, api, prefs, db)
    val etat = EcouteEtat()
    val catalogue = CatalogueLocal(app, api, prefs, db)
    /** Travaux qui doivent survivre à l'écran ou au service qui les lance (dernier signal de vie, synchronisation). */
    val portee = CoroutineScope(SupervisorJob() + Dispatchers.IO)
    /** Enrôlement, jeton du téléphone, configuration MDM et mode kiosque. */
    val gestion = Gestion(app, this)
}

class LabRecApp : Application() {
    lateinit var conteneur: Conteneur
        private set

    override fun onCreate() {
        super.onCreate()
        conteneur = Conteneur(this)
        val canal = NotificationChannel(CANAL_ECOUTE, getString(R.string.canal_ecoute), NotificationManager.IMPORTANCE_LOW)
            .apply { description = getString(R.string.canal_ecoute_desc) }
        val alertes = NotificationChannel(CANAL_ALERTES, getString(R.string.canal_alertes), NotificationManager.IMPORTANCE_HIGH)
            .apply { description = getString(R.string.canal_alertes_desc) }
        getSystemService(NotificationManager::class.java).createNotificationChannels(listOf(canal, alertes))
        // Des fenêtres sont peut-être restées en file depuis la dernière fois.
        Envoi.planifier(this)
        CatalogueLocal.planifier(this)
        ChienDeGardeWorker.planifier(this)
        // Configuration poussée par le MDM (serveur, code d'enrôlement, kiosque) : appliquée maintenant et à chaque changement.
        conteneur.gestion.demarrer()
    }

    companion object {
        const val CANAL_ECOUTE = "ecoute"
        const val CANAL_ALERTES = "alertes"
    }
}
