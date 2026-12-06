package com.gktsinai.absensi.data

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONArray
import org.json.JSONObject
import java.io.IOException
import java.util.concurrent.TimeUnit

class ApiException(val code: Int, message: String) : Exception(message)

class Api(private val store: Store) {
    private val client = OkHttpClient.Builder()
        .connectTimeout(10, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .build()

    private val json = "application/json".toMediaType()

    suspend fun get(path: String): JSONObject = call(builder(path).get())

    suspend fun getArray(path: String): JSONArray = JSONArray(raw(builder(path).get()).ifBlank { "[]" })

    suspend fun post(path: String, body: JSONObject = JSONObject()): JSONObject =
        call(builder(path).post(body.toString().toRequestBody(json)))

    suspend fun put(path: String, body: JSONObject = JSONObject()): JSONObject =
        call(builder(path).put(body.toString().toRequestBody(json)))

    suspend fun delete(path: String): JSONObject = call(builder(path).delete())

    private fun builder(path: String): Request.Builder {
        val b = Request.Builder()
            .url(store.server.trimEnd('/') + "/api/" + path.trimStart('/'))
            .header("Accept", "application/json")
        store.token?.let { b.header("Authorization", "Bearer $it") }
        return b
    }

    private suspend fun call(b: Request.Builder): JSONObject = raw(b).let { if (it.isBlank()) JSONObject() else JSONObject(it) }

    private suspend fun raw(b: Request.Builder): String = withContext(Dispatchers.IO) {
        try {
            client.newCall(b.build()).execute().use { resp ->
                val text = resp.body?.string().orEmpty()
                if (!resp.isSuccessful) throw ApiException(resp.code, pesanError(text, resp.code))
                text
            }
        } catch (e: IOException) {
            throw ApiException(0, "Tidak bisa terhubung ke server.")
        }
    }

    private fun pesanError(text: String, code: Int): String {
        val o = runCatching { JSONObject(text) }.getOrNull()
        // Pesan validasi Laravel: ambil error pertama bila ada.
        val first = o?.optJSONObject("errors")?.let { e -> e.keys().asSequence().firstOrNull()?.let { e.optJSONArray(it)?.optString(0) } }
        return first ?: o?.optString("message")?.takeIf { it.isNotBlank() } ?: when (code) {
            401 -> "Sesi login berakhir, silakan masuk lagi."
            403 -> "Anda tidak memiliki akses."
            404 -> "Data tidak ditemukan."
            else -> "Server error ($code)."
        }
    }
}
