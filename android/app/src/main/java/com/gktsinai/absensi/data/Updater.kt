package com.gktsinai.absensi.data

import android.content.Context
import android.content.Intent
import android.net.Uri
import android.provider.Settings
import androidx.core.content.FileProvider
import com.gktsinai.absensi.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.OkHttpClient
import okhttp3.Request
import org.json.JSONObject
import java.io.File
import java.io.IOException
import java.security.MessageDigest
import java.util.concurrent.TimeUnit

/** Info versi terbaru dari server (/api/app/versi). */
data class UpdateInfo(
    val available: Boolean,
    val versionCode: Int,
    val versionName: String,
    val notes: String?,
    val size: Long,
    val sha256: String?,
    val mandatory: Boolean,
    val url: String,
    val date: String?,
    val time: String? = null,
)

/**
 * Pembaruan APK tanpa Play Store: cek versi → unduh ke cache → cek sidik jari (SHA-256) → buka penginstal Android.
 * Penginstal tetap meminta konfirmasi "Instal" dari pengguna (aturan Android).
 */
class Updater(private val context: Context, private val store: Store) {
    private val client = OkHttpClient.Builder()
        .connectTimeout(15, TimeUnit.SECONDS)
        .readTimeout(60, TimeUnit.SECONDS)
        .build()

    private val dir get() = File(context.cacheDir, "update").apply { mkdirs() }

    private val prefs = context.getSharedPreferences("update", Context.MODE_PRIVATE)

    /** Cek otomatis paling sering sekali per 12 jam (saat aplikasi dibuka). */
    fun dueForAutoCheck(): Boolean = System.currentTimeMillis() - prefs.getLong("last_check", 0) > 12 * 3600_000L

    fun markChecked() = prefs.edit().putLong("last_check", System.currentTimeMillis()).apply()

    suspend fun check(): UpdateInfo = withContext(Dispatchers.IO) {
        val url = store.server.trimEnd('/') + "/api/app/versi?current=" + BuildConfig.VERSION_CODE
        val text = try {
            client.newCall(Request.Builder().url(url).header("Accept", "application/json").build()).execute().use { r ->
                if (!r.isSuccessful) throw ApiException(r.code, "Server error (${r.code}).")
                r.body?.string().orEmpty()
            }
        } catch (e: IOException) {
            throw ApiException(0, "Tidak bisa terhubung ke server.")
        }
        val o = JSONObject(text)
        UpdateInfo(
            available = o.optBoolean("available"),
            versionCode = o.optInt("version_code"),
            versionName = o.optString("version_name"),
            notes = o.str("notes"),
            size = o.optLong("size"),
            sha256 = o.str("sha256"),
            mandatory = o.optBoolean("mandatory"),
            url = o.optString("url"),
            date = o.str("date"),
            time = o.str("time"),
        )
    }

    /** Unduh APK; [onProgress] 0..1. File yang tidak utuh / tidak cocok sidik jarinya ditolak. */
    suspend fun download(info: UpdateInfo, onProgress: (Float) -> Unit): File = withContext(Dispatchers.IO) {
        dir.listFiles()?.forEach { it.delete() } // buang unduhan lama
        val file = File(dir, "gktsinai-absensi-${info.versionCode}.apk")
        val sha = MessageDigest.getInstance("SHA-256")
        try {
            client.newCall(Request.Builder().url(info.url).build()).execute().use { r ->
                if (!r.isSuccessful) throw ApiException(r.code, "Gagal mengunduh (${r.code}).")
                val body = r.body ?: throw ApiException(0, "Unduhan kosong.")
                val total = body.contentLength().takeIf { it > 0 } ?: info.size
                body.byteStream().use { input ->
                    file.outputStream().use { out ->
                        val buf = ByteArray(64 * 1024)
                        var done = 0L
                        while (true) {
                            val n = input.read(buf)
                            if (n < 0) break
                            out.write(buf, 0, n)
                            sha.update(buf, 0, n)
                            done += n
                            if (total > 0) onProgress((done.toFloat() / total).coerceAtMost(1f))
                        }
                    }
                }
            }
        } catch (e: IOException) {
            file.delete()
            throw ApiException(0, "Unduhan terputus. Periksa koneksi lalu coba lagi.")
        }
        val hex = sha.digest().joinToString("") { "%02x".format(it) }
        if (info.sha256 != null && !hex.equals(info.sha256, ignoreCase = true)) {
            file.delete()
            throw ApiException(0, "File unduhan rusak. Silakan coba lagi.")
        }
        file
    }

    /** Android 8+: aplikasi perlu izin "Instal aplikasi tidak dikenal" (cukup sekali). */
    fun canInstall(): Boolean = context.packageManager.canRequestPackageInstalls()

    fun openInstallPermission() {
        context.startActivity(
            Intent(Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES, Uri.parse("package:${context.packageName}"))
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK),
        )
    }

    fun install(file: File) {
        val uri = FileProvider.getUriForFile(context, "${context.packageName}.files", file)
        context.startActivity(
            Intent(Intent.ACTION_VIEW)
                .setDataAndType(uri, "application/vnd.android.package-archive")
                .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION or Intent.FLAG_ACTIVITY_NEW_TASK),
        )
    }
}
