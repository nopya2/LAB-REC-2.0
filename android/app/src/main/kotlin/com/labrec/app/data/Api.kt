package com.labrec.app.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonPrimitive
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.ByteArrayOutputStream
import java.util.concurrent.TimeUnit
import java.util.zip.GZIPOutputStream

@Serializable
data class LoginReponse(val token: String, val user: Utilisateur? = null)

@Serializable
data class Utilisateur(val id: Int? = null, val email: String = "", val nom: String? = null, val roles: List<String> = emptyList())

@Serializable
data class LieuDto(
    val id: Int,
    val nom: String,
    val type: String = "autre",
    val adresse: String? = null,
    val ville: String? = null,
    val latitude: Double? = null,
    val longitude: Double? = null,
    val exploitantNom: String? = null,
)

@Serializable
data class MatchRequete(
    val lieuId: Int,
    val appareilId: String,
    /** ISO 8601 UTC, instant du premier échantillon. */
    val capturedAt: String,
    val dureeSecondes: Double,
    val latitude: Double? = null,
    val longitude: Double? = null,
    val algoVersion: Int,
    val hashes: List<Int>,
    val offsets: List<Int>,
    val modele: String? = null,
    val versionAppli: String? = null,
)

@Serializable
data class OeuvreResume(val id: Int, val titre: String, val artiste: String, val isrc: String? = null)

@Serializable
data class DiffusionResume(val id: Int, val debut: String, val fin: String, val nbDetections: Int, val nouvelle: Boolean)

@Serializable
data class MatchReponse(
    val reconnu: Boolean = false,
    val oeuvre: OeuvreResume? = null,
    val score: Int = 0,
    val scoreSecond: Int = 0,
    val confiance: Double = 0.0,
    val decalageSecondes: Double? = null,
    val diffusion: DiffusionResume? = null,
    val motif: String = "",
    val dejaTraite: Boolean = false,
)

@Serializable
data class LigneCalculDto(val libelle: String, val detail: String = "", val montant: Double = 0.0)

@Serializable
data class EstimationDto(
    val periode: String,
    val debut: String,
    val fin: String,
    val bareme: String,
    val modeCalcul: String,
    val nbDiffusions: Int = 0,
    val montant: Double = 0.0,
    val devise: String = "XAF",
    val detail: List<LigneCalculDto> = emptyList(),
)

@Serializable
data class AvisResumeDto(
    val id: Int,
    val numero: String? = null,
    val periode: String,
    val statut: String,
    val montantTotal: Double = 0.0,
    val penalites: Double = 0.0,
    val montantPaye: Double = 0.0,
    val resteAPayer: Double = 0.0,
    val dateEcheance: String? = null,
    val devise: String = "XAF",
)

/** Situation d'un lieu vis-à-vis de la redevance (lecture seule) : GET /api/lieux/{id}/redevance. */
@Serializable
data class RedevanceLieuDto(
    val estimation: EstimationDto? = null,
    val dernierAvis: AvisResumeDto? = null,
    val impayes: List<AvisResumeDto> = emptyList(),
    val totalImpaye: Double = 0.0,
)

/** Signal de vie du téléphone : POST /api/appareils/signal, chaque minute pendant l'écoute. */
@Serializable
data class SignalRequete(
    val appareilId: String,
    val ecouteActive: Boolean,
    val lieuId: Int? = null,
    val batteriePct: Int? = null,
    val enCharge: Boolean? = null,
    val temperatureC: Double? = null,
    val reseau: String? = null,
    val fileAttente: Int? = null,
    val niveauDb: Double? = null,
    val niveauMoyenDb: Double? = null,
    val alerte: String? = null,
    val latitude: Double? = null,
    val longitude: Double? = null,
    val modele: String? = null,
    val versionAppli: String? = null,
)

@Serializable
data class SignalReponse(val delaiInactiviteMinutes: Int = 10, val lieu: LieuResume? = null)

@Serializable
data class LieuResume(val id: Int, val nom: String)

@Serializable
data class AppareilEnrole(val id: Int, val nom: String, val lieu: LieuResume? = null)

/** Réponse de POST /api/appareils/enroler (code à usage unique → jeton propre au téléphone). */
@Serializable
data class EnrolementReponse(val token: String, val expire: String? = null, val appareil: AppareilEnrole)

@Serializable
data class JetonReponse(val token: String, val expire: String? = null)

/** Index allégé du catalogue : [octets] null si le serveur répond 304 (la version locale est à jour). */
class IndexTelecharge(val octets: ByteArray?, val version: String?)

/** Erreur HTTP de l'API. [code] = 0 pour une erreur réseau. */
class ApiException(val code: Int, message: String) : Exception(message) {
    /** Inutile de réessayer : la requête elle-même est refusée. */
    val definitive: Boolean get() = code in 400..499 && code != 401 && code != 408 && code != 409 && code != 429
}

/** Client de l'API LAB REC (JSON simple, jeton JWT). */
class Api(private val prefs: Prefs) {
    private val json = Json { ignoreUnknownKeys = true; explicitNulls = false }
    private val client = OkHttpClient.Builder()
        .connectTimeout(10, TimeUnit.SECONDS)
        .readTimeout(20, TimeUnit.SECONDS)
        .writeTimeout(20, TimeUnit.SECONDS)
        .build()
    private val typeJson = "application/json".toMediaType()
    /** L'index peut peser quelques Mo : délai de lecture plus large. */
    private val clientLent = client.newBuilder().readTimeout(120, TimeUnit.SECONDS).build()

    companion object {
        const val ENTETE_CLIENT = "X-LabRec-Client"
    }

    suspend fun login(serveur: String, email: String, motDePasse: String): LoginReponse {
        val corps = json.encodeToString(mapOf("email" to email, "password" to motDePasse))
        // L'en-tête client demande un jeton longue durée : un téléphone d'écoute tourne des jours sans agent devant.
        return json.decodeFromString(executer("POST", "${serveur.trimEnd('/')}/api/login", corps, authentifie = false, entetes = mapOf(ENTETE_CLIENT to "android")))
    }

    /** [jeton] : celui de la session d'écoute, pour que le dernier signal parte même si l'agent vient de se déconnecter. */
    /** Échange un code d'enrôlement contre un jeton propre à ce téléphone (sans compte agent). */
    suspend fun enroler(serveur: String, code: String, appareilId: String, modele: String, versionAppli: String): EnrolementReponse {
        val corps = json.encodeToString(mapOf("code" to code, "appareilId" to appareilId, "modele" to modele, "versionAppli" to versionAppli))
        return json.decodeFromString(executer("POST", "${serveur.trimEnd('/')}/api/appareils/enroler", corps, authentifie = false))
    }

    /** Renouvelle le jeton du téléphone enrôlé avant son expiration. */
    suspend fun renouvelerJeton(): JetonReponse =
        json.decodeFromString(executer("POST", "${prefs.serveur}/api/appareils/jeton", "{}"))

    suspend fun signal(s: SignalRequete, jeton: String? = null): SignalReponse =
        json.decodeFromString(executer("POST", "${prefs.serveur}/api/appareils/signal", json.encodeToString(s), jeton = jeton))

    /** Télécharge l'index allégé du catalogue, sauf s'il n'a pas changé depuis [version] (ETag). */
    suspend fun indexLocal(version: String?): IndexTelecharge = withContext(Dispatchers.IO) {
        val req = Request.Builder().url("${prefs.serveur}/api/catalogue/index-local")
            .apply { prefs.token?.let { header("Authorization", "Bearer $it") } }
            .apply { if (version != null) header("If-None-Match", "\"$version\"") }
            .build()
        try {
            // OkHttp demande et décompresse le gzip lui-même : on reçoit le binaire brut.
            clientLent.newCall(req).execute().use { r ->
                when {
                    r.code == 304 -> IndexTelecharge(null, version)
                    !r.isSuccessful -> throw ApiException(r.code, messageErreur(r.code, r.body?.string().orEmpty()))
                    else -> IndexTelecharge(r.body!!.bytes(), r.header("X-LabRec-Index-Version") ?: r.header("ETag")?.trim('"'))
                }
            }
        } catch (e: ApiException) {
            throw e
        } catch (e: java.io.IOException) {
            throw ApiException(0, "Serveur injoignable (${e.message ?: e.javaClass.simpleName})")
        }
    }

    suspend fun lieux(): List<LieuDto> =
        json.decodeFromString(executer("GET", "${prefs.serveur}/api/lieux?actif=true&itemsPerPage=500&order[nom]=asc", null))

    suspend fun redevance(lieuId: Int): RedevanceLieuDto =
        json.decodeFromString(executer("GET", "${prefs.serveur}/api/lieux/$lieuId/redevance", null))

    /**
     * Les empreintes partent compressées en gzip (~60 % de données en moins, donc un forfait plus petit).
     * Un serveur pas encore à jour lit ce corps comme du JSON invalide (400) : on renvoie alors en clair
     * et on n'essaie plus de compresser jusqu'au redémarrage de l'appli. Le serveur est idempotent sur
     * (appareil, capturedAt), un renvoi ne compte jamais deux fois.
     */
    suspend fun match(requete: MatchRequete): MatchReponse {
        val url = "${prefs.serveur}/api/match"
        val corps = json.encodeToString(requete)
        if (compressionRefusee) return json.decodeFromString(executer("POST", url, corps))
        return try {
            json.decodeFromString(executer("POST", url, corps, compresser = true))
        } catch (e: ApiException) {
            if (e.code != 400 && e.code != 415) throw e
            val reponse = executer("POST", url, corps)
            compressionRefusee = true
            json.decodeFromString(reponse)
        }
    }

    @Volatile private var compressionRefusee = false

    private fun gzip(texte: String): ByteArray {
        val sortie = ByteArrayOutputStream(texte.length / 2)
        GZIPOutputStream(sortie).use { it.write(texte.toByteArray(Charsets.UTF_8)) }
        return sortie.toByteArray()
    }

    private suspend fun executer(methode: String, url: String, corps: String?, authentifie: Boolean = true, entetes: Map<String, String> = emptyMap(), jeton: String? = null, compresser: Boolean = false): String =
        withContext(Dispatchers.IO) {
            val corpsHttp = when {
                corps == null -> null
                compresser -> gzip(corps).toRequestBody(typeJson)
                else -> corps.toRequestBody(typeJson)
            }
            val req = Request.Builder().url(url)
                .header("Accept", "application/json")
                .apply { entetes.forEach { (k, v) -> header(k, v) } }
                .apply { if (authentifie) (jeton ?: prefs.token)?.let { header("Authorization", "Bearer $it") } }
                .apply { if (compresser && corps != null) header("Content-Encoding", "gzip") }
                .method(methode, corpsHttp)
                .build()
            try {
                client.newCall(req).execute().use { r ->
                    val texte = r.body?.string().orEmpty()
                    if (!r.isSuccessful) throw ApiException(r.code, messageErreur(r.code, texte))
                    texte
                }
            } catch (e: ApiException) {
                throw e
            } catch (e: java.io.IOException) {
                throw ApiException(0, "Serveur injoignable (${e.message ?: e.javaClass.simpleName})")
            }
        }

    private fun messageErreur(code: Int, texte: String): String {
        val detail = runCatching {
            val o = json.parseToJsonElement(texte) as JsonObject
            listOf("detail", "message", "title", "hydra:description").firstNotNullOfOrNull { o[it]?.jsonPrimitive?.contentOrNull }
        }.getOrNull()
        return when (code) {
            401 -> if (detail?.contains("credentials", true) == true) "Identifiants incorrects" else "Session expirée, reconnectez-vous"
            403 -> detail ?: "Accès refusé"
            else -> detail ?: "Erreur $code"
        }
    }
}
