package com.labrec.app

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import com.labrec.app.ui.LabRecRoot
import com.labrec.app.ui.LabRecTheme

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        val conteneur = (application as LabRecApp).conteneur
        setContent {
            LabRecTheme {
                LabRecRoot(conteneur)
            }
        }
    }
}
