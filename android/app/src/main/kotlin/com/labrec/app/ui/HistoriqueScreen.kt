package com.labrec.app.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Warning
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.ListItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.labrec.app.Conteneur
import com.labrec.app.data.db.Statut
import kotlinx.coroutines.launch

/** Historique local des fenêtres analysées sur ce téléphone. */
@Composable
fun HistoriqueScreen(c: Conteneur, modifier: Modifier) {
    val lignes by c.db.historique().recents().collectAsStateWithLifecycle(emptyList())
    var seulementReconnus by rememberSaveable { mutableStateOf(true) }
    val scope = rememberCoroutineScope()
    val affichees = if (seulementReconnus) lignes.filter { it.statut == Statut.RECONNU } else lignes

    Column(modifier.fillMaxSize()) {
        Row(Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 8.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            FilterChip(seulementReconnus, { seulementReconnus = true }, label = { Text("Reconnus") })
            FilterChip(!seulementReconnus, { seulementReconnus = false }, label = { Text("Tout") })
            Row(Modifier.weight(1f), horizontalArrangement = Arrangement.End) {
                TextButton(onClick = { scope.launch { c.db.historique().vider() } }) { Text("Effacer") }
            }
        }
        HorizontalDivider()
        if (affichees.isEmpty()) {
            Text("Rien pour l'instant.", Modifier.padding(24.dp), color = Ardoise)
        }
        LazyColumn(contentPadding = PaddingValues(bottom = 16.dp)) {
            items(affichees, key = { it.id }) { h ->
                ListItem(
                    leadingContent = {
                        when (h.statut) {
                            Statut.RECONNU -> Icon(Icons.Default.CheckCircle, null, tint = VertForet)
                            Statut.INCONNU -> Icon(Icons.Default.Close, null, tint = Ardoise)
                            Statut.EN_ATTENTE -> Icon(Icons.Default.Refresh, null, tint = OrangeOkoume)
                            Statut.ERREUR -> Icon(Icons.Default.Warning, null, tint = RougeAlerte)
                        }
                    },
                    headlineContent = {
                        Text(
                            when (h.statut) {
                                Statut.RECONNU -> "${h.titre} — ${h.artiste}"
                                Statut.INCONNU -> "Non reconnu"
                                Statut.EN_ATTENTE -> h.titreLocal?.let { "$it (reconnu hors ligne)" } ?: "En attente d'envoi"
                                Statut.ERREUR -> "Refusé par le serveur"
                            },
                            fontWeight = if (h.statut == Statut.RECONNU) FontWeight.SemiBold else FontWeight.Normal,
                        )
                    },
                    supportingContent = {
                        val details = buildList {
                            add(heure(h.captureLe))
                            add(h.lieuNom)
                            if (h.statut == Statut.RECONNU) add("score ${h.score}, ${(h.confiance * 100).toInt()} %")
                            if (h.nouvelleDiffusion) add("nouvelle diffusion")
                            if (h.statut != Statut.RECONNU) h.message?.let { add(it) }
                        }
                        Text(details.joinToString(" · "))
                    },
                )
            }
        }
    }
}
