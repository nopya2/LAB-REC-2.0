package com.labrec.app

import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager
import com.labrec.app.data.Api
import com.labrec.app.data.Prefs
import com.labrec.app.data.db.AppDatabase
import com.labrec.app.ecoute.EcouteEtat
import com.labrec.app.envoi.Envoi

/** Dépendances de l'appli (injection manuelle, suffisante pour le prototype). */
class Conteneur(app: Application) {
    val prefs = Prefs(app)
    val api = Api(prefs)
    val db = AppDatabase.creer(app)
    val envoi = Envoi(app, api, prefs, db)
    val etat = EcouteEtat()
}

class LabRecApp : Application() {
    lateinit var conteneur: Conteneur
        private set

    override fun onCreate() {
        super.onCreate()
        conteneur = Conteneur(this)
        val canal = NotificationChannel(CANAL_ECOUTE, getString(R.string.canal_ecoute), NotificationManager.IMPORTANCE_LOW)
            .apply { description = getString(R.string.canal_ecoute_desc) }
        getSystemService(NotificationManager::class.java).createNotificationChannel(canal)
        // Des fenêtres sont peut-être restées en file depuis la dernière fois.
        Envoi.planifier(this)
    }

    companion object {
        const val CANAL_ECOUTE = "ecoute"
    }
}
