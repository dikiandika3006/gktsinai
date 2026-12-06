package com.gktsinai.absensi.data

import org.json.JSONArray
import org.json.JSONObject

data class ActivityTypeItem(val id: Int, val name: String, val countOnly: Boolean, val umum: Boolean)

data class Profile(
    val userName: String,
    val church: String,
    val today: String,
    val kebaktian: List<String>,
    val types: List<ActivityTypeItem>,
    val sumber: List<Pair<String, String>>,
) {
    companion object {
        fun from(o: JSONObject) = Profile(
            userName = o.optJSONObject("user")?.optString("name").orEmpty(),
            church = o.optString("church"),
            today = o.optString("today"),
            kebaktian = o.optJSONArray("kebaktian").strings(),
            types = o.optJSONArray("types").objects().map {
                ActivityTypeItem(it.getInt("id"), it.optString("name"), it.optBoolean("count_only"), it.optBoolean("umum"))
            },
            sumber = o.optJSONArray("sumber").objects().map { it.optString("key") to it.optString("label") },
        )
    }
}

data class SessionInfo(
    val id: Int,
    val title: String,
    val date: String,
    val countOnly: Boolean,
    val manualCount: Int?,
    val guestUrl: String?,
)

data class Member(
    val id: Int,
    val code: String?,
    val name: String,
    val alias: String?,
    val familyId: Int?,
    val familyCode: String?,
    val familyHead: String?,
    val region: String?,
    val pasif: Boolean,
) {
    /** Teks pencarian: nama, alias, kode, dan kepala keluarga (huruf kecil). */
    val key: String = Cari.dasar(listOfNotNull(name, alias, code, familyHead, familyCode).joinToString(" "))

    /** Kunci fonetik nama, alias, dan kepala keluarga (lihat [Cari]). */
    val bunyi: String = Cari.fonetik(listOfNotNull(name, alias, familyHead).joinToString(" "))

    /** Huruf depan tiap kata nama, mis. "ys" untuk Yohanes Setiawan. */
    val inisial: String = Cari.inisial(name)

    companion object {
        fun from(o: JSONObject) = Member(
            id = o.getInt("id"),
            code = o.str("c"),
            name = o.optString("n"),
            alias = o.str("a"),
            familyId = if (o.isNull("f")) null else o.optInt("f"),
            familyCode = o.str("fk"),
            familyHead = o.str("fh"),
            region = o.str("r"),
            pasif = o.optBoolean("p"),
        )
    }
}

data class GuestItem(val id: Int?, val name: String, val at: String?)

/** Hasil pencarian tamu lama. */
data class GuestFound(val id: Int, val name: String, val city: String?, val phone: String?, val visits: Int)

/** Isian form tamu baru. */
data class GuestForm(
    val name: String = "",
    val phone: String = "",
    val city: String = "",
    val cameWith: String = "",
    val source: String? = null,
    val originChurch: String = "",
    val consent: Boolean = false,
)

/** Satu centang/batal-centang yang belum terkirim ke server. */
data class PendingOp(val memberId: Int, val at: String, val undo: Boolean) {
    fun toJson(): JSONObject = JSONObject().put("member_id", memberId).put("at", at).put("undo", undo)

    companion object {
        fun from(o: JSONObject) = PendingOp(o.getInt("member_id"), o.optString("at"), o.optBoolean("undo"))
    }
}

fun JSONObject.str(name: String): String? = if (isNull(name)) null else optString(name).takeIf { it.isNotBlank() }

fun JSONArray?.objects(): List<JSONObject> = if (this == null) emptyList() else (0 until length()).map { getJSONObject(it) }

fun JSONArray?.strings(): List<String> = if (this == null) emptyList() else (0 until length()).map { getString(it) }

/** {member_id: waktu} dari JSON. Laravel mengirim [] (array kosong) bila tidak ada isinya. */
fun JSONObject.presentMap(name: String): Map<Int, String> {
    val o = optJSONObject(name) ?: return emptyMap()
    return o.keys().asSequence().associate { it.toInt() to o.optString(it) }
}
