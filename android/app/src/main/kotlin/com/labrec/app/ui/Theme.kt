package com.labrec.app.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBarColors
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.labrec.app.R

/*
 * Charte graphique LAB REC — mêmes jetons que le backoffice (backoffice/src/styles.scss).
 * Contrastes vérifiés : tout texte ≥ 4,5:1 sur son fond ; l'orange pur (3:1 sur blanc)
 * ne sert qu'au logo et aux icônes, jamais au texte sur fond clair.
 */
val BleuEstuaire = Color(0xFF1259A8)      // primaire : boutons, liens, sélection (6,9:1 sur blanc)
val BleuEstuaireFonce = Color(0xFF0D4685)
val BleuEstuairePale = Color(0xFFE7EEF6)  // fonds « primaire » pâles
val OrangeOkoume = Color(0xFFE8731A)      // accent de marque : logo, icônes, anneau d'écoute
val OrangeTexte = Color(0xFFB3530C)       // orange lisible en texte sur fond clair (5,1:1)
val OrangePale = Color(0xFFFDF1E8)
val NuitAkanda = Color(0xFF0B1F33)        // barres d'application, écran de connexion
val VertForet = Color(0xFF1F7A4D)         // états positifs (reconnu, en écoute, file vide)
val RougeAlerte = Color(0xFFD63939)
val RougeTexte = Color(0xFFB42318)
val RougePale = Color(0xFFFBEBEB)
val Sable = Color(0xFFF7F5F0)             // fond d'écran
val Encre = Color(0xFF1D2430)             // texte principal
val Ardoise = Color(0xFF5B6675)           // texte secondaire (5,4:1 sur sable)
val Bordure = Color(0xFFDCE1E7)           // séparateurs, jamais pour du texte

private val couleurs = lightColorScheme(
    primary = BleuEstuaire,
    onPrimary = Color.White,
    primaryContainer = BleuEstuairePale,
    onPrimaryContainer = BleuEstuaireFonce,
    // Material se sert de « secondary » pour l'indicateur de la barre de navigation : bleu pâle comme le menu actif du backoffice.
    secondary = BleuEstuaire,
    onSecondary = Color.White,
    secondaryContainer = BleuEstuairePale,
    onSecondaryContainer = BleuEstuaireFonce,
    tertiary = OrangeTexte,
    onTertiary = Color.White,
    tertiaryContainer = OrangePale,
    onTertiaryContainer = Encre,
    background = Sable,
    onBackground = Encre,
    surface = Color.White,
    onSurface = Encre,
    surfaceVariant = Color(0xFFEEF1F4),
    onSurfaceVariant = Ardoise,
    surfaceContainerLowest = Color.White,
    surfaceContainerLow = Color.White,
    surfaceContainer = Color.White,
    surfaceContainerHigh = Color.White,
    surfaceContainerHighest = Color.White,
    outlineVariant = Bordure,
    error = RougeTexte,
    onError = Color.White,
    errorContainer = RougePale,
    onErrorContainer = RougeTexte,
)

@Composable
fun LabRecTheme(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = couleurs, content = content)
}

/** Barre d'application « Nuit d'Akanda », texte et icônes blancs. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun couleursBarre(): TopAppBarColors = TopAppBarDefaults.topAppBarColors(
    containerColor = NuitAkanda,
    titleContentColor = Color.White,
    navigationIconContentColor = Color.White,
    actionIconContentColor = Color.White,
)

/** Symbole (onde sonore orange dans un disque bleu nuit) suivi du nom, pour les barres sombres. */
@Composable
fun TitreMarque(texte: String = "LAB REC") {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Image(painterResource(R.drawable.ic_launcher), contentDescription = null, modifier = Modifier.size(30.dp))
        Spacer(Modifier.width(10.dp))
        Text(texte, fontWeight = FontWeight.Bold)
    }
}
