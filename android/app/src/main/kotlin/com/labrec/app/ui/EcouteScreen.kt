package com.labrec.app.ui

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.LocationOn
import androidx.compose.material.icons.filled.PlayArrow
import androidx.compose.material.icons.filled.Warning
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.labrec.app.Conteneur
import com.labrec.app.ecoute.EcouteService
import kotlinx.coroutines.delay
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

@Composable
fun EcouteScreen(c: Conteneur, modifier: Modifier, onChangerLieu: () -> Unit) {
    val context = LocalContext.current
    val etat by c.etat.etat.collectAsStateWithLifecycle()
    val session by c.prefs.session.collectAsStateWithLifecycle()
    val enAttente by c.db.captures().nombre().collectAsStateWithLifecycle(0)
    val dernier by c.db.historique().dernierReconnu().collectAsStateWithLifecycle(null)
    val sessionExpiree by c.envoi.sessionExpiree.collectAsStateWithLifecycle()
    var refusMicro by remember { mutableStateOf(false) }
    var maintenant by remember { mutableLongStateOf(System.currentTimeMillis()) }
    LaunchedEffect(Unit) { while (true) { maintenant = System.currentTimeMillis(); delay(1000) } }

    val permissions = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { res ->
        if (res[Manifest.permission.RECORD_AUDIO] == true) {
            refusMicro = false
            EcouteService.demarrer(context)
        } else {
            refusMicro = true
        }
    }

    fun demarrer() {
        val demandees = buildList {
            add(Manifest.permission.RECORD_AUDIO)
            add(Manifest.permission.ACCESS_FINE_LOCATION)
            add(Manifest.permission.ACCESS_COARSE_LOCATION)
            if (Build.VERSION.SDK_INT >= 33) add(Manifest.permission.POST_NOTIFICATIONS)
        }
        if (demandees.all { ContextCompat.checkSelfPermission(context, it) == PackageManager.PERMISSION_GRANTED }) {
            EcouteService.demarrer(context)
        } else {
            permissions.launch(demandees.toTypedArray())
        }
    }

    Column(
        modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Card(Modifier.fillMaxWidth()) {
            Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                Icon(Icons.Default.LocationOn, null, tint = OrangeOkoume)
                Spacer(Modifier.width(12.dp))
                Column(Modifier.weight(1f)) {
                    Text("Lieu", style = MaterialTheme.typography.labelMedium, color = Ardoise)
                    Text(session.lieuNom ?: "—", style = MaterialTheme.typography.titleMedium)
                }
                TextButton(onClick = onChangerLieu, enabled = !etat.actif) { Text("Changer") }
            }
        }

        if (sessionExpiree) {
            Alerte("Session expirée : les fenêtres sont gardées en file. Déconnectez-vous puis reconnectez-vous pour les envoyer.")
        }
        if (refusMicro) Alerte("LAB REC a besoin du micro pour écouter la musique du lieu. Aucun son n'est envoyé : seulement des empreintes.")
        etat.erreur?.let { Alerte(it) }

        Column(Modifier.fillMaxWidth().padding(vertical = 8.dp), horizontalAlignment = Alignment.CenterHorizontally) {
            Button(
                onClick = { if (etat.actif) EcouteService.arreter(context) else demarrer() },
                shape = CircleShape,
                modifier = Modifier.size(150.dp),
                // Arrêté : bouton primaire bleu. En écoute : disque nuit cerclé d'orange (texte blanc 16,7:1).
                colors = ButtonDefaults.buttonColors(containerColor = if (etat.actif) NuitAkanda else BleuEstuaire),
                border = if (etat.actif) BorderStroke(5.dp, OrangeOkoume) else null,
            ) {
                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    if (!etat.actif) Icon(Icons.Default.PlayArrow, null, Modifier.size(48.dp))
                    Text(if (etat.actif) "ARRÊTER" else "ÉCOUTER", fontWeight = FontWeight.Bold, fontSize = 18.sp)
                }
            }
            Spacer(Modifier.height(12.dp))
            Text(
                if (etat.actif) "En écoute depuis ${duree(maintenant - (etat.demarreLe ?: maintenant))}" else "Écoute arrêtée",
                style = MaterialTheme.typography.titleMedium,
                color = if (etat.actif) VertForet else Ardoise,
            )
            Text(etat.statut, color = Ardoise, style = MaterialTheme.typography.bodySmall)
        }

        if (etat.actif) {
            Card(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text("Niveau sonore : %.0f dBFS".format(etat.niveauDb), style = MaterialTheme.typography.labelMedium)
                    LinearProgressIndicator(
                        progress = { ((etat.niveauDb + 70f) / 70f).coerceIn(0f, 1f) },
                        modifier = Modifier.fillMaxWidth(),
                        color = if (etat.niveauDb < -60) Ardoise else VertForet,
                        trackColor = Bordure,
                    )
                    Text("${etat.nbFenetres} fenêtres analysées · ${etat.nbReconnues} reconnues", color = Ardoise, style = MaterialTheme.typography.bodySmall)
                    etat.micro?.let { Text("Micro : $it", color = Ardoise, style = MaterialTheme.typography.bodySmall) }
                    Text(
                        if (etat.latitude != null) "GPS : %.5f, %.5f".format(etat.latitude, etat.longitude) else "GPS : en attente de position",
                        color = Ardoise, style = MaterialTheme.typography.bodySmall,
                    )
                }
            }
        }

        Card(Modifier.fillMaxWidth(), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer)) {
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text("Dernier titre reconnu", style = MaterialTheme.typography.labelMedium, color = BleuEstuaireFonce)
                val d = dernier
                if (d == null) {
                    Text("Aucun pour l'instant", color = Ardoise)
                } else {
                    Text(d.titre ?: "?", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
                    Text(d.artiste ?: "", style = MaterialTheme.typography.titleMedium)
                    Text(
                        "${heure(d.captureLe)} · ${d.lieuNom} · score ${d.score} · confiance ${(d.confiance * 100).toInt()} %",
                        color = Ardoise, style = MaterialTheme.typography.bodySmall,
                    )
                }
            }
        }

        Card(Modifier.fillMaxWidth()) {
            Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                Text("En attente d'envoi", Modifier.weight(1f))
                Text("$enAttente", fontWeight = FontWeight.Bold, color = if (enAttente > 0) OrangeTexte else VertForet)
            }
        }
        RedevanceCarte(c, session.lieuId)
        Text(
            "Le téléphone capte 12 s toutes les 6 s et n'envoie que des empreintes numériques (aucun enregistrement sonore ne quitte l'appareil).",
            color = Ardoise, style = MaterialTheme.typography.bodySmall,
        )
    }
}

@Composable
private fun Alerte(texte: String) {
    Card(Modifier.fillMaxWidth(), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.errorContainer)) {
        Row(Modifier.padding(12.dp), verticalAlignment = Alignment.CenterVertically) {
            Icon(Icons.Default.Warning, null, tint = RougeAlerte)
            Spacer(Modifier.width(8.dp))
            Text(texte, color = MaterialTheme.colorScheme.onErrorContainer)
        }
    }
}

private fun duree(ms: Long): String {
    val s = ms / 1000
    return if (s < 3600) "%d min %02d s".format(s / 60, s % 60) else "%d h %02d min".format(s / 3600, (s % 3600) / 60)
}

fun heure(epochMs: Long): String = SimpleDateFormat("dd/MM HH:mm:ss", Locale.FRANCE).format(Date(epochMs))
