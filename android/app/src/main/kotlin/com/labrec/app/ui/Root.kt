package com.labrec.app.ui

import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ExitToApp
import androidx.compose.material.icons.filled.Home
import androidx.compose.material.icons.filled.List
import androidx.compose.material.icons.filled.Place
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.labrec.app.Conteneur
import com.labrec.app.ecoute.EcouteService

private enum class Onglet { ECOUTE, HISTORIQUE, LIEU }

/** Navigation : connexion → choix du lieu → écoute / historique. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun LabRecRoot(c: Conteneur) {
    val session by c.prefs.session.collectAsStateWithLifecycle()
    val etat by c.etat.etat.collectAsStateWithLifecycle()
    var onglet by rememberSaveable { mutableStateOf(Onglet.ECOUTE) }
    var confirmerDeconnexion by rememberSaveable { mutableStateOf(false) }
    val context = LocalContext.current
    val config by c.gestion.config.collectAsStateWithLifecycle()

    if (session.token == null) {
        LoginScreen(c)
        return
    }
    // Téléphone enrôlé : son lieu est fixé par l'administrateur, il ne le choisit qu'une fois si le code n'en prévoyait pas.
    if (session.lieuId == null || (onglet == Onglet.LIEU && !session.appareil)) {
        LieuScreen(c, ecouteActive = etat.actif, onChoisi = { onglet = Onglet.ECOUTE }, onRetour = if (session.lieuId != null) ({ onglet = Onglet.ECOUTE }) else null)
        return
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { TitreMarque() },
                colors = couleursBarre(),
                actions = {
                    // En kiosque, le téléphone reste connecté : pas de déconnexion sur place.
                    if (!config.modeKiosque) {
                        IconButton(onClick = { confirmerDeconnexion = true }) { Icon(Icons.Default.ExitToApp, "Se déconnecter") }
                    }
                },
            )
        },
        bottomBar = {
            NavigationBar {
                NavigationBarItem(onglet == Onglet.ECOUTE, { onglet = Onglet.ECOUTE }, { Icon(Icons.Default.Home, null) }, label = { Text("Écoute") })
                NavigationBarItem(onglet == Onglet.HISTORIQUE, { onglet = Onglet.HISTORIQUE }, { Icon(Icons.Default.List, null) }, label = { Text("Historique") })
                if (!session.appareil) {
                    NavigationBarItem(false, { onglet = Onglet.LIEU }, { Icon(Icons.Default.Place, null) }, label = { Text("Lieu") })
                }
            }
        },
    ) { padding ->
        when (onglet) {
            Onglet.HISTORIQUE -> HistoriqueScreen(c, Modifier.padding(padding))
            else -> EcouteScreen(c, Modifier.padding(padding), onChangerLieu = { onglet = Onglet.LIEU })
        }
    }

    if (confirmerDeconnexion) {
        AlertDialog(
            onDismissRequest = { confirmerDeconnexion = false },
            title = { Text("Se déconnecter ?") },
            text = { Text("L'écoute sera arrêtée. Les fenêtres en attente d'envoi sont conservées et partiront à la prochaine connexion.") },
            confirmButton = {
                TextButton(onClick = {
                    EcouteService.arreter(context)
                    c.prefs.deconnecter()
                    confirmerDeconnexion = false
                }) { Text("Se déconnecter") }
            },
            dismissButton = { TextButton(onClick = { confirmerDeconnexion = false }) { Text("Annuler") } },
        )
    }
}
