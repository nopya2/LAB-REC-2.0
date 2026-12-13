import org.jetbrains.kotlin.gradle.dsl.JvmTarget

// Module Kotlin pur (JVM) : l'algorithme d'empreinte, testable sans téléphone.
plugins {
    alias(libs.plugins.kotlin.jvm)
}

java {
    sourceCompatibility = JavaVersion.VERSION_17
    targetCompatibility = JavaVersion.VERSION_17
}

kotlin {
    compilerOptions {
        jvmTarget.set(JvmTarget.JVM_17)
    }
}

dependencies {
    testImplementation(libs.junit)
}

tasks.test {
    // Vecteurs de test partagés avec le backend PHP.
    systemProperty("labrec.vectors", rootProject.file("../docs/test-vectors").absolutePath)
    testLogging {
        events("passed", "failed", "skipped")
        showStandardStreams = true
        exceptionFormat = org.gradle.api.tasks.testing.logging.TestExceptionFormat.FULL
    }
}
