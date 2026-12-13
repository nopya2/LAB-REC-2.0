package com.labrec.app.data.db

import android.content.Context
import androidx.room.AutoMigration
import androidx.room.ColumnInfo
import androidx.room.Dao
import androidx.room.Index
import androidx.room.Database
import androidx.room.Entity
import androidx.room.Insert
import androidx.room.PrimaryKey
import androidx.room.Query
import androidx.room.Room
import androidx.room.RoomDatabase
import kotlinx.coroutines.flow.Flow
import java.nio.ByteBuffer
import java.nio.ByteOrder

/**
 * Fenêtre d'écoute dont les empreintes n'ont pas encore été acceptées par le serveur
 * (pas de réseau, serveur indisponible). Les hashes sont stockés en binaire compact.
 */
@Entity(tableName = "capture_en_attente")
data class CaptureEnAttente(
    @PrimaryKey(autoGenerate = true) val id: Long = 0,
    val lieuId: Int,
    val lieuNom: String,
    /** Epoch ms du premier échantillon. */
    val captureLe: Long,
    val dureeSecondes: Double,
    val latitude: Double?,
    val longitude: Double?,
    val algoVersion: Int,
    /** Paires (hash, trame) en int32 petit-boutiste. */
    val empreintes: ByteArray,
    val tentatives: Int = 0,
    val derniereErreur: String? = null,
    val historiqueId: Long = 0,
) {
    fun hashes(): Pair<List<Int>, List<Int>> {
        val bb = ByteBuffer.wrap(empreintes).order(ByteOrder.LITTLE_ENDIAN)
        val n = empreintes.size / 8
        val h = ArrayList<Int>(n)
        val t = ArrayList<Int>(n)
        repeat(n) {
            h.add(bb.int)
            t.add(bb.int)
        }
        return h to t
    }

    companion object {
        fun encoder(hashes: List<Int>, offsets: List<Int>): ByteArray {
            val bb = ByteBuffer.allocate(hashes.size * 8).order(ByteOrder.LITTLE_ENDIAN)
            for (i in hashes.indices) bb.putInt(hashes[i]).putInt(offsets[i])
            return bb.array()
        }
    }

    override fun equals(other: Any?) = other is CaptureEnAttente && other.id == id
    override fun hashCode() = id.hashCode()
}

enum class Statut { RECONNU, INCONNU, EN_ATTENTE, ERREUR }

/** Historique local, affiché à l'agent. */
@Entity(tableName = "historique")
data class Historique(
    @PrimaryKey(autoGenerate = true) val id: Long = 0,
    val captureLe: Long,
    val lieuNom: String,
    val statut: Statut,
    val titre: String? = null,
    val artiste: String? = null,
    val score: Int = 0,
    val confiance: Double = 0.0,
    val nbHashes: Int = 0,
    val nouvelleDiffusion: Boolean = false,
    val message: String? = null,
    /** Résultat provisoire de la reconnaissance sur le téléphone (« Titre — Artiste »), quand le serveur était injoignable. */
    @ColumnInfo(defaultValue = "NULL") val titreLocal: String? = null,
)

/**
 * Diffusion comptée par le téléphone lui-même (règles du serveur, voir CompteurLocal), en ligne comme hors ligne.
 * Sert à l'affichage pour l'agent ; le serveur recompte à partir des empreintes envoyées et fait foi.
 */
@Entity(tableName = "diffusion_locale", indices = [Index("lieuId", "oeuvreId", "debut")])
data class DiffusionLocale(
    @PrimaryKey(autoGenerate = true) val id: Long = 0,
    val lieuId: Int,
    val oeuvreId: Int,
    val titre: String,
    val artiste: String,
    /** Secondes epoch. */
    val debut: Long,
    val fin: Long,
    val nbDetections: Int,
    /** true si au moins une détection vient de la reconnaissance locale (réseau absent). */
    val horsLigne: Boolean,
)

@Dao
interface CaptureDao {
    @Insert
    suspend fun ajouter(c: CaptureEnAttente): Long

    @Query("SELECT * FROM capture_en_attente ORDER BY captureLe ASC LIMIT :n")
    suspend fun plusAnciennes(n: Int): List<CaptureEnAttente>

    @Query("DELETE FROM capture_en_attente WHERE id = :id")
    suspend fun supprimer(id: Long)

    @Query("UPDATE capture_en_attente SET tentatives = tentatives + 1, derniereErreur = :erreur WHERE id = :id")
    suspend fun echec(id: Long, erreur: String)

    @Query("SELECT COUNT(*) FROM capture_en_attente")
    fun nombre(): Flow<Int>

    /** Au-delà, les plus anciennes sont abandonnées (≈ 7 jours d'écoute continue). */
    @Query("DELETE FROM capture_en_attente WHERE id IN (SELECT id FROM capture_en_attente ORDER BY captureLe ASC LIMIT :n)")
    suspend fun purgerPlusAnciennes(n: Int)

    @Query("SELECT COUNT(*) FROM capture_en_attente")
    suspend fun compter(): Int
}

@Dao
interface HistoriqueDao {
    @Insert
    suspend fun ajouter(h: Historique): Long

    @Query("SELECT * FROM historique ORDER BY captureLe DESC LIMIT 500")
    fun recents(): Flow<List<Historique>>

    @Query("SELECT * FROM historique WHERE statut = 'RECONNU' ORDER BY captureLe DESC LIMIT 1")
    fun dernierReconnu(): Flow<Historique?>

    @Query("UPDATE historique SET titreLocal = :titreLocal WHERE id = :id")
    suspend fun majLocal(id: Long, titreLocal: String?)

    @Query("UPDATE historique SET statut = :statut, titre = :titre, artiste = :artiste, score = :score, confiance = :confiance, nouvelleDiffusion = :nouvelle, message = :message WHERE id = :id")
    suspend fun maj(id: Long, statut: Statut, titre: String?, artiste: String?, score: Int, confiance: Double, nouvelle: Boolean, message: String?)

    @Query("DELETE FROM historique WHERE captureLe < :avant")
    suspend fun purger(avant: Long)

    @Query("DELETE FROM historique")
    suspend fun vider()
}

@Dao
interface DiffusionLocaleDao {
    @Query("SELECT * FROM diffusion_locale WHERE lieuId = :lieuId AND oeuvreId = :oeuvreId AND debut <= :a AND fin >= :de")
    suspend fun voisines(lieuId: Int, oeuvreId: Int, de: Long, a: Long): List<DiffusionLocale>

    @Insert
    suspend fun ajouter(d: DiffusionLocale): Long

    @Query("UPDATE diffusion_locale SET debut = :debut, fin = :fin, nbDetections = :nb, horsLigne = horsLigne OR :horsLigne WHERE id = :id")
    suspend fun etendre(id: Long, debut: Long, fin: Long, nb: Int, horsLigne: Boolean)

    @Query("DELETE FROM diffusion_locale WHERE id IN (:ids)")
    suspend fun supprimer(ids: List<Long>)

    @Query("SELECT * FROM diffusion_locale WHERE debut >= :depuis ORDER BY debut DESC LIMIT 200")
    fun depuis(depuis: Long): Flow<List<DiffusionLocale>>

    @Query("DELETE FROM diffusion_locale WHERE fin < :avant")
    suspend fun purger(avant: Long)

    @Query("DELETE FROM diffusion_locale")
    suspend fun vider()
}

@Database(
    entities = [CaptureEnAttente::class, Historique::class, DiffusionLocale::class],
    version = 2,
    exportSchema = true,
    autoMigrations = [AutoMigration(from = 1, to = 2)],
)
abstract class AppDatabase : RoomDatabase() {
    abstract fun captures(): CaptureDao
    abstract fun historique(): HistoriqueDao
    abstract fun diffusionsLocales(): DiffusionLocaleDao

    companion object {
        fun creer(context: Context): AppDatabase =
            Room.databaseBuilder(context, AppDatabase::class.java, "labrec.db").build()
    }
}
