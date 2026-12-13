package com.labrec.app.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CircularProgressIndicator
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
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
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
                    Text("Connexion agent", style = MaterialTheme.typography.titleMedium)
                    OutlinedTextField(
                        serveur, { serveur = it }, Modifier.fillMaxWidth(), label = { Text("Serveur") }, singleLine = true,
                        supportingText = { Text("Émulateur : http://10.0.2.2:8080 — téléphone : http://IP-du-PC:8080") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri, imeAction = ImeAction.Next),
                    )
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
