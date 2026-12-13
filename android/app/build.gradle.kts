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

        // URL proposée par défaut à la connexion (modifiable dans l'appli).
        // 10.0.2.2 = la machine hôte vue depuis l'émulateur Android.
        // Adresse proposée à la connexion ; pour un vrai téléphone : ./gradlew assembleDebug -Plabrec.serveur=http://<IP du PC>:8080
        val serveur = (project.findProperty("labrec.serveur") as String?) ?: "http://10.0.2.2:8080"
        buildConfigField("String", "SERVEUR_PAR_DEFAUT", "\"$serveur\"")
    }

    buildTypes {
        release {
            isMinifyEnabled = false
            // Prototype : signé avec la clé de debug pour pouvoir installer l'APK release directement.
            signingConfig = signingConfigs.getByName("debug")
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
