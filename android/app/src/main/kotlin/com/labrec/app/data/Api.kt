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
import java.util.concurrent.TimeUnit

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

    suspend fun login(serveur: String, email: String, motDePasse: String): LoginReponse {
        val corps = json.encodeToString(mapOf("email" to email, "password" to motDePasse))
        return json.decodeFromString(executer("POST", "${serveur.trimEnd('/')}/api/login", corps, authentifie = false))
    }

    suspend fun lieux(): List<LieuDto> =
        json.decodeFromString(executer("GET", "${prefs.serveur}/api/lieux?actif=true&itemsPerPage=500&order[nom]=asc", null))

    suspend fun redevance(lieuId: Int): RedevanceLieuDto =
        json.decodeFromString(executer("GET", "${prefs.serveur}/api/lieux/$lieuId/redevance", null))

    suspend fun match(requete: MatchRequete): MatchReponse =
        json.decodeFromString(executer("POST", "${prefs.serveur}/api/match", json.encodeToString(requete)))

    private suspend fun executer(methode: String, url: String, corps: String?, authentifie: Boolean = true): String =
        withContext(Dispatchers.IO) {
            val req = Request.Builder().url(url)
                .header("Accept", "application/json")
                .apply { if (authentifie) prefs.token?.let { header("Authorization", "Bearer $it") } }
                .method(methode, corps?.toRequestBody(typeJson))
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
