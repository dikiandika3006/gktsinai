package com.gktsinai.absensi.data

import android.content.Context
import androidx.core.content.edit
import com.gktsinai.absensi.BuildConfig
import org.json.JSONArray
import org.json.JSONObject
import java.io.File

/** Penyimpanan lokal: token, profil, dan cache per sesi (daftar jemaat + antrean belum terkirim). */
class Store(context: Context) {
    private val prefs = context.getSharedPreferences("absensi", Context.MODE_PRIVATE)
    private val dir = File(context.filesDir, "sesi").apply { mkdirs() }

    var server: String
        get() = prefs.getString("server", null) ?: BuildConfig.DEFAULT_SERVER
        set(v) = prefs.edit { putString("server", v.trim().trimEnd('/')) }

    var token: String?
        get() = prefs.getString("token", null)
        set(v) = prefs.edit { putString("token", v) }

    var lastUsername: String
        get() = prefs.getString("username", "").orEmpty()
        set(v) = prefs.edit { putString("username", v) }

    var profileJson: JSONObject?
        get() = prefs.getString("profile", null)?.let { runCatching { JSONObject(it) }.getOrNull() }
        set(v) = prefs.edit { putString("profile", v?.toString()) }

    /** Pilihan terakhir di layar beranda: jenis ibadah + kebaktian. */
    var lastTypeId: Int
        get() = prefs.getInt("last_type", -1)
        set(v) = prefs.edit { putInt("last_type", v) }

    var lastKebaktian: String?
        get() = prefs.getString("last_kebaktian", null)
        set(v) = prefs.edit { putString("last_kebaktian", v) }

    /** "Ingat saya": username + password diisi otomatis di layar login. Password dienkripsi dengan Android Keystore. */
    var ingatSaya: Boolean
        get() = prefs.getBoolean("ingat_saya", true)
        set(v) = prefs.edit { putBoolean("ingat_saya", v) }

    var savedPassword: String?
        get() = prefs.getString("pw", null)?.let { runCatching { Sandi.buka(it) }.getOrNull() }
        set(v) = prefs.edit { if (v == null) remove("pw") else putString("pw", runCatching { Sandi.kunci(v) }.getOrNull()) }

    /** Pengaturan tampilan; tidak ikut terhapus saat logout. */
    var skalaTeks: Float
        get() = prefs.getFloat("skala_teks", 1f)
        set(v) = prefs.edit { putFloat("skala_teks", v) }

    var tema: Int
        get() = prefs.getInt("tema", 0)
        set(v) = prefs.edit { putInt("tema", v) }

    var kontras: Boolean
        get() = prefs.getBoolean("kontras", false)
        set(v) = prefs.edit { putBoolean("kontras", v) }

    fun clearLogin() {
        prefs.edit { remove("token"); remove("profile") }
        dir.listFiles()?.filter { it.name.startsWith("data_") }?.forEach { it.delete() }
    }

    fun readData(sessionId: Int): JSONObject? =
        File(dir, "data_$sessionId.json").takeIf { it.exists() }?.let { runCatching { JSONObject(it.readText()) }.getOrNull() }

    fun writeData(sessionId: Int, o: JSONObject) = File(dir, "data_$sessionId.json").writeText(o.toString())

    fun readQueue(sessionId: Int): List<PendingOp> =
        File(dir, "queue_$sessionId.json").takeIf { it.exists() }
            ?.let { f -> runCatching { JSONArray(f.readText()).objects().map(PendingOp::from) }.getOrNull() }
            .orEmpty()

    fun queuedSessions(): List<Int> =
        dir.listFiles()?.mapNotNull { Regex("""queue_(\d+)\.json""").matchEntire(it.name)?.groupValues?.get(1)?.toInt() }.orEmpty()

    fun writeQueue(sessionId: Int, ops: List<PendingOp>) {
        val f = File(dir, "queue_$sessionId.json")
        if (ops.isEmpty()) f.delete() else f.writeText(JSONArray(ops.map { it.toJson() }).toString())
    }
}
