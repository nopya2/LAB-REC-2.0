package com.labrec.app.ui

import androidx.compose.animation.animateContentSize
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.KeyboardArrowDown
import androidx.compose.material.icons.filled.KeyboardArrowUp
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Warning
import androidx.compose.material3.Card
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.labrec.app.Conteneur
import com.labrec.app.data.ApiException
import com.labrec.app.data.AvisResumeDto
import com.labrec.app.data.RedevanceLieuDto
import java.text.NumberFormat
import java.util.Locale

private data class Statut(val libelle: String, val couleur: Color, val fond: Color, val icone: ImageVector)

private val STATUTS = mapOf(
    "emis" to Statut("Émis, en attente de paiement", BleuEstuaireFonce, BleuEstuairePale, Icons.Default.Info),
    "paye_partiellement" to Statut("Payé partiellement", OrangeTexte, OrangePale, Icons.Default.Info),
    "paye" to Statut("Payé", VertForet, Color(0xFFE8F3ED), Icons.Default.CheckCircle),
    "en_retard" to Statut("En retard", RougeTexte, RougePale, Icons.Default.Warning),
)

private fun montant(v: Double, devise: String = "XAF"): String {
    val f = NumberFormat.getIntegerInstance(Locale.FRANCE)
    return "${f.format(Math.round(v))} ${if (devise == "XAF") "FCFA" else devise}"
}

private fun jour(iso: String?): String = iso?.take(10)?.split("-")?.reversed()?.joinToString("/") ?: "—"

/**
 * Redevance du lieu choisi, en lecture seule : estimation de la période en cours (diffusions à ce jour)
 * et situation des avis (dernier avis, impayés). L'agent n'enregistre rien ici : les paiements se saisissent au backoffice.
 */
@Composable
fun RedevanceCarte(c: Conteneur, lieuId: Int?) {
    if (lieuId == null) return
    var donnees by remember(lieuId) { mutableStateOf<RedevanceLieuDto?>(null) }
    var erreur by remember(lieuId) { mutableStateOf<String?>(null) }
    var chargement by remember(lieuId) { mutableStateOf(true) }
    var masquee by remember(lieuId) { mutableStateOf(false) }
    var detail by remember { mutableStateOf(false) }
    var essai by remember { mutableIntStateOf(0) }

    LaunchedEffect(lieuId, essai) {
        chargement = true
        erreur = null
        try {
            donnees = c.api.redevance(lieuId)
        } catch (e: ApiException) {
            // 403/404 : fonction non disponible pour ce compte ou ce serveur → la carte disparaît.
            if (e.code == 403 || e.code == 404) masquee = true else erreur = e.message
        }
        chargement = false
    }
    if (masquee) return

    Card(Modifier.fillMaxWidth().animateContentSize()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("Redevance du lieu", style = MaterialTheme.typography.labelMedium, color = Ardoise, modifier = Modifier.weight(1f))
                if (chargement) {
                    CircularProgressIndicator(Modifier.size(18.dp), strokeWidth = 2.dp)
                } else {
                    IconButton(onClick = { essai++ }, modifier = Modifier.size(28.dp)) { Icon(Icons.Default.Refresh, "Actualiser la redevance", tint = Ardoise) }
                }
            }
            erreur?.let { Text(it, color = RougeTexte, style = MaterialTheme.typography.bodySmall) }
            val d = donnees ?: return@Column

            val e = d.estimation
            if (e == null) {
                Text("Aucun barème ne s'applique à ce lieu.", color = Ardoise)
            } else {
                Text(montant(e.montant, e.devise), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
                Text(
                    "Estimation ${e.periode} · ${e.nbDiffusions} diffusion(s) à ce jour",
                    color = Ardoise, style = MaterialTheme.typography.bodySmall,
                )
                Text(e.bareme, color = Ardoise, style = MaterialTheme.typography.bodySmall)
                if (e.detail.isNotEmpty()) {
                    TextButton(onClick = { detail = !detail }, contentPadding = androidx.compose.foundation.layout.PaddingValues(0.dp)) {
                        Text(if (detail) "Masquer le calcul" else "Voir le calcul")
                        Icon(if (detail) Icons.Default.KeyboardArrowUp else Icons.Default.KeyboardArrowDown, null)
                    }
                    if (detail) {
                        e.detail.forEach { l ->
                            Row(Modifier.fillMaxWidth()) {
                                Column(Modifier.weight(1f)) {
                                    Text(l.libelle, style = MaterialTheme.typography.bodyMedium)
                                    if (l.detail.isNotBlank()) Text(l.detail, color = Ardoise, style = MaterialTheme.typography.bodySmall)
                                }
                                Spacer(Modifier.width(8.dp))
                                Text(montant(l.montant, e.devise), style = MaterialTheme.typography.bodyMedium)
                            }
                        }
                    }
                }
            }

            HorizontalDivider(color = Bordure, modifier = Modifier.padding(vertical = 4.dp))
            val dernier = d.dernierAvis
            if (dernier == null) {
                Text("Aucun avis émis pour ce lieu.", color = Ardoise, style = MaterialTheme.typography.bodyMedium)
            } else {
                Text("Dernier avis", style = MaterialTheme.typography.labelMedium, color = Ardoise)
                LigneAvis(dernier)
            }
            if (d.impayes.isNotEmpty()) {
                val autres = d.impayes.filter { it.id != dernier?.id }
                autres.forEach { LigneAvis(it) }
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text("Total impayé", Modifier.weight(1f), fontWeight = FontWeight.Medium)
                    Text(montant(d.totalImpaye, dernier?.devise ?: "XAF"), fontWeight = FontWeight.Bold, color = RougeTexte)
                }
            }
        }
    }
}

@Composable
private fun LigneAvis(a: AvisResumeDto) {
    val s = STATUTS[a.statut] ?: Statut(a.statut, Ardoise, Sable, Icons.Default.Info)
    Column(verticalArrangement = Arrangement.spacedBy(2.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text("${a.numero ?: "—"} · ${a.periode}", Modifier.weight(1f), style = MaterialTheme.typography.bodyMedium)
            Text(montant(a.montantTotal, a.devise), style = MaterialTheme.typography.bodyMedium)
        }
        Row(
            Modifier.background(s.fond, RoundedCornerShape(6.dp)).padding(horizontal = 8.dp, vertical = 2.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Icon(s.icone, null, tint = s.couleur, modifier = Modifier.size(14.dp))
            Spacer(Modifier.width(4.dp))
            // Statut en texte (pas seulement en couleur) ; reste dû et échéance pour les avis non soldés.
            val suite = if (a.resteAPayer > 0) " · reste ${montant(a.resteAPayer, a.devise)} · échéance ${jour(a.dateEcheance)}" else ""
            Text(s.libelle + suite, color = s.couleur, style = MaterialTheme.typography.labelSmall)
        }
    }
}
