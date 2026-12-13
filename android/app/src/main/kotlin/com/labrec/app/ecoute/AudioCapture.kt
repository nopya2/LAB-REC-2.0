package com.labrec.app.ecoute

import android.annotation.SuppressLint
import android.content.Context
import android.media.AudioFormat
import android.media.AudioManager
import android.media.AudioRecord
import android.media.MediaRecorder
import android.util.Log
import com.labrec.fingerprint.FingerprintConfig
import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.sin

/**
 * Capture micro continue en mono 11 025 Hz, dans un tampon circulaire qui garde
 * toujours les [secondes] dernières secondes. Si le téléphone refuse 11 025 Hz, on
 * enregistre à 44 100 Hz et on décime par 4 (filtre passe-bas anti-repliement).
 *
 * Source audio : UNPROCESSED si disponible, sinon VOICE_RECOGNITION — les deux évitent
 * le contrôle de gain et la réduction de bruit « voix », qui abîment la musique.
 */
class AudioCapture(private val context: Context, secondes: Int = 12) {
    private val sr = FingerprintConfig.SAMPLE_RATE
    private val capacite = secondes * sr
    private val tampon = ShortArray(capacite)
    private var ecrits = 0L
    private val verrou = Any()

    @Volatile private var actif = false
    private var thread: Thread? = null
    var description: String = ""
        private set

    /** Nombre d'échantillons (à 11 025 Hz) capturés depuis le démarrage. */
    val total: Long get() = synchronized(verrou) { ecrits }

    @SuppressLint("MissingPermission") // vérifiée par l'appelant
    fun demarrer() {
        if (actif) return
        val source = choisirSource()
        val (rec, facteur) = ouvrir(source, sr, 1) ?: ouvrir(source, 44_100, 4) ?: ouvrir(source, 22_050, 2)
            ?: throw IllegalStateException("Impossible d'ouvrir le micro (11 025, 22 050 et 44 100 Hz refusés).")
        description = "source ${nomSource(source)}, ${rec.sampleRate} Hz" + if (facteur > 1) " décimé ÷$facteur" else ""
        Log.i("LabRec", "Micro : $description")
        actif = true
        rec.startRecording()
        thread = Thread({ boucle(rec, facteur) }, "labrec-micro").apply { priority = Thread.MAX_PRIORITY; start() }
    }

    fun arreter() {
        actif = false
        thread?.join(2000)
        thread = null
    }

    /** Copie des [n] derniers échantillons, ou null s'il n'y en a pas encore assez. */
    fun derniers(n: Int = capacite): ShortArray? = synchronized(verrou) {
        if (ecrits < n) return null
        val out = ShortArray(n)
        val fin = (ecrits % capacite).toInt()
        val debut = ((fin - n) % capacite + capacite) % capacite
        if (debut + n <= capacite) {
            System.arraycopy(tampon, debut, out, 0, n)
        } else {
            val premier = capacite - debut
            System.arraycopy(tampon, debut, out, 0, premier)
            System.arraycopy(tampon, 0, out, premier, n - premier)
        }
        out
    }

    private fun boucle(rec: AudioRecord, facteur: Int) {
        val lecture = ShortArray(2048 * facteur)
        val decimateur = if (facteur > 1) Decimateur(facteur) else null
        val sortie = ShortArray(lecture.size)
        try {
            while (actif) {
                val n = rec.read(lecture, 0, lecture.size)
                if (n <= 0) {
                    if (n < 0) Log.w("LabRec", "AudioRecord.read = $n")
                    continue
                }
                val m = decimateur?.traiter(lecture, n, sortie) ?: run { System.arraycopy(lecture, 0, sortie, 0, n); n }
                synchronized(verrou) {
                    for (i in 0 until m) {
                        tampon[(ecrits % capacite).toInt()] = sortie[i]
                        ecrits++
                    }
                }
            }
        } finally {
            runCatching { rec.stop() }
            rec.release()
        }
    }

    @SuppressLint("MissingPermission")
    private fun ouvrir(source: Int, frequence: Int, facteur: Int): Pair<AudioRecord, Int>? {
        val min = AudioRecord.getMinBufferSize(frequence, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT)
        if (min <= 0) return null
        return try {
            val rec = AudioRecord(source, frequence, AudioFormat.CHANNEL_IN_MONO, AudioFormat.ENCODING_PCM_16BIT, maxOf(min * 4, frequence))
            if (rec.state == AudioRecord.STATE_INITIALIZED) rec to facteur else { rec.release(); null }
        } catch (e: Exception) {
            Log.w("LabRec", "AudioRecord $frequence Hz refusé", e)
            null
        }
    }

    private fun choisirSource(): Int {
        val am = context.getSystemService(AudioManager::class.java)
        val brut = am?.getProperty(AudioManager.PROPERTY_SUPPORT_AUDIO_SOURCE_UNPROCESSED) == "true"
        return if (brut) MediaRecorder.AudioSource.UNPROCESSED else MediaRecorder.AudioSource.VOICE_RECOGNITION
    }

    private fun nomSource(s: Int) = when (s) {
        MediaRecorder.AudioSource.UNPROCESSED -> "UNPROCESSED"
        MediaRecorder.AudioSource.VOICE_RECOGNITION -> "VOICE_RECOGNITION"
        else -> "MIC"
    }
}

/** Décimation entière avec un filtre RIF passe-bas (sinus cardinal fenêtré, Blackman). */
private class Decimateur(private val facteur: Int) {
    private val taps = 16 * facteur + 1
    private val coef = DoubleArray(taps).also { c ->
        val fc = 0.45 / facteur // coupure ≈ 0,9 × Nyquist de sortie
        val m = taps - 1
        var somme = 0.0
        for (i in 0..m) {
            val x = i - m / 2.0
            val sinc = if (x == 0.0) 2 * fc else sin(2 * PI * fc * x) / (PI * x)
            val w = 0.42 - 0.5 * cos(2 * PI * i / m) + 0.08 * cos(4 * PI * i / m)
            c[i] = sinc * w
            somme += c[i]
        }
        for (i in 0..m) c[i] /= somme
    }
    private val historique = DoubleArray(taps)
    private var pos = 0
    private var phase = 0

    fun traiter(entree: ShortArray, n: Int, sortie: ShortArray): Int {
        var k = 0
        for (i in 0 until n) {
            historique[pos] = entree[i].toDouble()
            pos = (pos + 1) % taps
            if (++phase == facteur) {
                phase = 0
                var acc = 0.0
                for (j in 0 until taps) acc += coef[j] * historique[(pos + j) % taps]
                sortie[k++] = acc.coerceIn(-32768.0, 32767.0).toInt().toShort()
            }
        }
        return k
    }
}
