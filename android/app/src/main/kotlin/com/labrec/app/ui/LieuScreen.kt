package com.labrec.app.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowBack
import androidx.compose.material.icons.filled.Place
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ListItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.labrec.app.Conteneur
import com.labrec.app.data.ApiException
import com.labrec.app.data.LieuDto

private val libellesTypes = mapOf(
    "bar" to "Bar", "snack_bar" to "Snack-bar", "maquis" to "Maquis", "restaurant" to "Restaurant",
    "boite_de_nuit" to "Boîte de nuit", "hotel" to "Hôtel", "commerce" to "Commerce", "autre" to "Autre",
)

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun LieuScreen(c: Conteneur, ecouteActive: Boolean, onChoisi: () -> Unit, onRetour: (() -> Unit)?) {
    var lieux by remember { mutableStateOf<List<LieuDto>?>(null) }
    var erreur by remember { mutableStateOf<String?>(null) }
    var recherche by remember { mutableStateOf("") }
    var essai by remember { mutableIntStateOf(0) }

    LaunchedEffect(essai) {
        erreur = null
        lieux = null
        try {
            lieux = c.api.lieux()
        } catch (e: ApiException) {
            if (e.code == 401) c.prefs.deconnecter()
            erreur = e.message
        }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("Choisir le lieu") },
                navigationIcon = { onRetour?.let { IconButton(onClick = it) { Icon(Icons.Default.ArrowBack, "Retour") } } },
                actions = { IconButton(onClick = { essai++ }) { Icon(Icons.Default.Refresh, "Actualiser") } },
                colors = couleursBarre(),
            )
        },
    ) { padding ->
        Column(Modifier.padding(padding).fillMaxSize()) {
            if (ecouteActive) {
                Card(Modifier.fillMaxWidth().padding(12.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.tertiaryContainer)) {
                    Text("Arrêtez l'écoute avant de changer de lieu.", Modifier.padding(12.dp))
                }
            }
            if (c.prefs.session.value.appareil) {
                Card(Modifier.fillMaxWidth().padding(12.dp), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.secondaryContainer)) {
                    Text("Choix définitif : ce téléphone restera attaché à ce lieu. Seul un administrateur pourra ensuite le déplacer.", Modifier.padding(12.dp))
                }
            }
            OutlinedTextField(
                recherche, { recherche = it }, Modifier.fillMaxWidth().padding(12.dp),
                placeholder = { Text("Rechercher un lieu, une ville…") }, leadingIcon = { Icon(Icons.Default.Search, null) }, singleLine = true,
            )
            when {
                erreur != null -> Column(Modifier.fillMaxWidth().padding(24.dp), horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Text(erreur!!, color = MaterialTheme.colorScheme.error)
                    Button(onClick = { essai++ }) { Text("Réessayer") }
                }
                lieux == null -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
                else -> {
                    val q = recherche.trim().lowercase()
                    val filtres = lieux!!.filter { q.isEmpty() || it.nom.lowercase().contains(q) || (it.ville ?: "").lowercase().contains(q) }
                    if (filtres.isEmpty()) {
                        Text("Aucun lieu. Les lieux sont créés dans le backoffice.", Modifier.padding(24.dp), color = Ardoise)
                    }
                    LazyColumn(contentPadding = PaddingValues(bottom = 24.dp)) {
                        items(filtres, key = { it.id }) { l ->
                            ListItem(
                                headlineContent = { Text(l.nom) },
                                supportingContent = { Text(listOfNotNull(libellesTypes[l.type] ?: l.type, l.ville, l.exploitantNom).joinToString(" · ")) },
                                leadingContent = { Icon(Icons.Default.Place, null, tint = OrangeOkoume) },
                                modifier = Modifier.clickable(enabled = !ecouteActive) {
                                    c.prefs.choisirLieu(l.id, l.nom)
                                    onChoisi()
                                },
                            )
                        }
                    }
                }
            }
        }
    }
}
