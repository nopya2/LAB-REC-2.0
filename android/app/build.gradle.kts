import java.util.Properties

plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.compose)
    alias(libs.plugins.kotlin.serialization)
    alias(libs.plugins.ksp)
}

android {
    namespace = "com.labrec.app"
    compileSdk = 37

    defaultConfig {
        applicationId = "com.labrec.app"
        minSdk = 26
        targetSdk = 36
        versionCode = 1
        versionName = "1.0.0"
    }

    // Signature de l'APK release. La clé et ses mots de passe restent hors du dépôt :
    // android/signature.properties (ignoré par git, créé par creer-cle-signature.ps1) ou variables
    // d'environnement LABREC_KEYSTORE, LABREC_KEYSTORE_PASSWORD, LABREC_KEY_ALIAS, LABREC_KEY_PASSWORD.
    // Sans clé, l'APK release est signé avec la clé de debug (prototype) et Gradle le signale.
    val signature = Properties().apply {
        val f = rootProject.file("signature.properties")
        if (f.exists()) f.inputStream().use { load(it) }
    }
    fun reglage(cle: String, env: String): String? = signature.getProperty(cle) ?: System.getenv(env)
    val keystore = reglage("storeFile", "LABREC_KEYSTORE")?.let { file(it) }?.takeIf { it.exists() }

    signingConfigs {
        if (keystore != null) {
            create("labrec") {
                storeFile = keystore
                storePassword = reglage("storePassword", "LABREC_KEYSTORE_PASSWORD")
                keyAlias = reglage("keyAlias", "LABREC_KEY_ALIAS") ?: "labrec"
                keyPassword = reglage("keyPassword", "LABREC_KEY_PASSWORD") ?: reglage("storePassword", "LABREC_KEYSTORE_PASSWORD")
            }
        }
    }

    // Adresse proposée à la connexion (modifiable dans l'appli, ou imposée par le MDM).
    // Debug : la machine hôte vue depuis l'émulateur (10.0.2.2) ; release : le serveur de production.
    // -Plabrec.serveur=… remplace les deux, par ex. pour un vrai téléphone sur le Wi-Fi du PC.
    val serveurForce = project.findProperty("labrec.serveur") as String?

    buildTypes {
        debug {
            buildConfigField("String", "SERVEUR_PAR_DEFAUT", "\"${serveurForce ?: "http://10.0.2.2:8080"}\"")
        }
        release {
            buildConfigField("String", "SERVEUR_PAR_DEFAUT", "\"${serveurForce ?: "http://69.62.105.6:8080"}\"")
            isMinifyEnabled = false
            signingConfig = if (keystore != null) {
                signingConfigs.getByName("labrec")
            } else {
                logger.warn("LAB REC : aucune clé de signature (android/signature.properties) : APK release signé avec la clé de debug.")
                signingConfigs.getByName("debug")
            }
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    buildFeatures {
        compose = true
        buildConfig = true
    }
}

ksp {
    arg("room.schemaLocation", "$projectDir/schemas")
}

dependencies {
    implementation(project(":fingerprint"))

    implementation(libs.androidx.core.ktx)
    implementation(libs.androidx.activity.compose)
    implementation(libs.androidx.lifecycle.runtime.compose)
    implementation(libs.androidx.lifecycle.viewmodel.compose)
    implementation(libs.androidx.lifecycle.service)
    implementation(platform(libs.compose.bom))
    implementation(libs.compose.ui)
    implementation(libs.compose.ui.tooling.preview)
    implementation(libs.compose.material3)
    implementation(libs.compose.material.icons)
    debugImplementation(libs.compose.ui.tooling)

    implementation(libs.room.runtime)
    implementation(libs.room.ktx)
    ksp(libs.room.compiler)
    implementation(libs.work.runtime.ktx)

    implementation(libs.okhttp)
    implementation(libs.kotlinx.serialization.json)
    implementation(libs.kotlinx.coroutines.android)

    testImplementation(libs.junit)
}
