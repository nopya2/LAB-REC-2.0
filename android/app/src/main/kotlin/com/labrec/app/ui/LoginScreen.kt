package com.labrec.app.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.labrec.app.Conteneur
import com.labrec.app.R
import com.labrec.app.envoi.Envoi
import kotlinx.coroutines.launch

@Composable
fun LoginScreen(c: Conteneur) {
    var serveur by rememberSaveable { mutableStateOf(c.prefs.serveur) }
    var email by rememberSaveable { mutableStateOf(c.prefs.session.value.email ?: "") }
    var motDePasse by remember { mutableStateOf("") }
    var erreur by remember { mutableStateOf<String?>(null) }
    var enCours by remember { mutableStateOf(false) }
    val config by c.gestion.config.collectAsStateWithLifecycle()
    val erreurAuto by c.gestion.erreurEnrolement.collectAsStateWithLifecycle()
    // Un téléphone de terrain s'enrôle avec un code ; le compte agent reste possible (tests, dépannage).
    var modeCode by rememberSaveable { mutableStateOf(true) }
    var code by rememberSaveable { mutableStateOf("") }
    config.serveur?.let { if (serveur != it) serveur = it }
    val scope = rememberCoroutineScope()
    val context = androidx.compose.ui.platform.LocalContext.current

    fun connecter() {
        enCours = true
        erreur = null
        scope.launch {
            try {
                val r = c.api.login(serveur.trim(), email.trim(), motDePasse)
                c.prefs.serveur = serveur.trim()
                c.prefs.connecter(r.token, r.user?.nom, email.trim())
                c.envoi.sessionExpiree.value = false
                Envoi.planifier(context)
                // Premier téléchargement du catalogue embarqué, pour pouvoir compter hors ligne dès maintenant.
                c.portee.launch { c.catalogue.synchroniser() }
            } catch (e: Exception) {
                erreur = e.message
            } finally {
                enCours = false
            }
        }
    }

    fun enroler() {
        enCours = true
        erreur = null
        scope.launch {
            try {
                c.gestion.enroler(serveur.trim().trimEnd('/'), code.trim())
            } catch (e: Exception) {
                erreur = e.message
            } finally {
                enCours = false
            }
        }
    }

    Box(Modifier.fillMaxSize().background(NuitAkanda).systemBarsPadding().imePadding(), contentAlignment = Alignment.Center) {
        Column(
            Modifier.fillMaxWidth().verticalScroll(rememberScrollState()).padding(24.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            Image(painterResource(R.drawable.ic_launcher), contentDescription = null, modifier = Modifier.size(88.dp))
            Text("LAB REC", color = Color.White, fontSize = 34.sp, fontWeight = FontWeight.Bold)
            Text("Comptage des diffusions musicales — Gabon", color = Color.White.copy(alpha = 0.8f))
            Spacer(Modifier.height(8.dp))
            Card(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(20.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        FilterChip(modeCode, { modeCode = true; erreur = null }, label = { Text("Code d'enrôlement") })
                        FilterChip(!modeCode, { modeCode = false; erreur = null }, label = { Text("Compte agent") })
                    }
                    OutlinedTextField(
                        serveur, { serveur = it }, Modifier.fillMaxWidth(), label = { Text("Serveur") }, singleLine = true,
                        readOnly = config.serveur != null,
                        supportingText = {
                            Text(if (config.serveur != null) "Imposé par la gestion de flotte (MDM)." else "Émulateur : http://10.0.2.2:8080 — téléphone : http://IP-du-PC:8080")
                        },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri, imeAction = ImeAction.Next),
                    )
                    if (modeCode) {
                        OutlinedTextField(
                            code, { code = it.uppercase().take(12) }, Modifier.fillMaxWidth(), label = { Text("Code d'enrôlement") }, singleLine = true,
                            placeholder = { Text("ABCD-2345") },
                            supportingText = { Text("Créé par un administrateur dans le backoffice (Terrain › Appareils). Le téléphone reçoit son propre jeton, révocable.") },
                            keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Characters, keyboardType = KeyboardType.Ascii, imeAction = ImeAction.Done),
                            keyboardActions = KeyboardActions(onDone = { if (code.isNotBlank() && serveur.startsWith("http") && !enCours) enroler() }),
                        )
                        (erreur ?: erreurAuto)?.let { Text(it, color = MaterialTheme.colorScheme.error) }
                        Button(
                            onClick = ::enroler,
                            enabled = !enCours && code.isNotBlank() && serveur.startsWith("http"),
                            modifier = Modifier.fillMaxWidth().height(48.dp),
                        ) {
                            if (enCours) CircularProgressIndicator(Modifier.size(20.dp), color = Color.White, strokeWidth = 2.dp) else Text("Enrôler ce téléphone")
                        }
                        return@Column
                    }
                    OutlinedTextField(
                        email, { email = it }, Modifier.fillMaxWidth(), label = { Text("E-mail") }, singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next),
                    )
                    OutlinedTextField(
                        motDePasse, { motDePasse = it }, Modifier.fillMaxWidth(), label = { Text("Mot de passe") }, singleLine = true,
                        visualTransformation = PasswordVisualTransformation(),
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
                    )
                    erreur?.let { Text(it, color = MaterialTheme.colorScheme.error) }
                    Button(
                        onClick = ::connecter,
                        enabled = !enCours && email.isNotBlank() && motDePasse.isNotBlank() && serveur.startsWith("http"),
                        modifier = Modifier.fillMaxWidth().height(48.dp),
                    ) {
                        if (enCours) CircularProgressIndicator(Modifier.size(20.dp), color = Color.White, strokeWidth = 2.dp) else Text("Se connecter")
                    }
                }
            }
        }
    }
}
