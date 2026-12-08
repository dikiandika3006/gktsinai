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
    /** Hak akses fitur (mengikuti peran di web). */
    val aksesLaporan: Boolean,
    val aksesJemaat: Boolean,
    val tambahJemaat: Boolean,
    val aksesPerhatian: Boolean,
    /** Pilihan form jemaat: (key, label). */
    val kelamin: List<Pair<String, String>>,
    val hubungan: List<Pair<String, String>>,
    val keanggotaan: List<Pair<String, String>>,
    val wilayah: List<Pair<String, String>>,
) {
    companion object {
        fun from(o: JSONObject): Profile {
            val akses = o.optJSONObject("akses")
            val opsi = o.optJSONObject("opsi")
            return Profile(
                userName = o.optJSONObject("user")?.optString("name").orEmpty(),
                church = o.optString("church"),
                today = o.optString("today"),
                kebaktian = o.optJSONArray("kebaktian").strings(),
                types = o.optJSONArray("types").objects().map {
                    ActivityTypeItem(it.getInt("id"), it.optString("name"), it.optBoolean("count_only"), it.optBoolean("umum"))
                },
                sumber = o.optJSONArray("sumber").pairs(),
                aksesLaporan = akses?.optBoolean("laporan") == true,
                aksesJemaat = akses?.optBoolean("jemaat") == true,
                tambahJemaat = akses?.optBoolean("tambah_jemaat") == true,
                aksesPerhatian = akses?.optBoolean("perhatian") == true,
                kelamin = opsi?.optJSONArray("kelamin").pairs(),
                hubungan = opsi?.optJSONArray("hubungan").pairs(),
                keanggotaan = opsi?.optJSONArray("keanggotaan").pairs(),
                wilayah = opsi?.optJSONArray("wilayah").pairs(),
            )
        }
    }
}

// ---------------- Laporan ----------------

/** Satu kebaktian (KU I / KU II / Gabungan) dalam satu Minggu. */
data class LapKebaktian(val nama: String, val jemaat: Int, val tamu: Int, val total: Int)

/** Ibadah Umum satu Minggu: KU I, KU II, Gabungan dihitung satu ibadah. */
data class LapMinggu(val date: String, val kebaktian: List<LapKebaktian>, val jemaat: Int, val tamu: Int, val total: Int) {
    companion object {
        fun from(o: JSONObject) = LapMinggu(
            o.optString("date"),
            o.optJSONArray("kebaktian").objects().map { LapKebaktian(it.optString("nama"), it.optInt("jemaat"), it.optInt("tamu"), it.optInt("total")) },
            o.optInt("jemaat"), o.optInt("tamu"), o.optInt("total"),
        )
    }
}

data class Laporan(val minggu: List<LapMinggu>, val rata: Double, val tamu: Int)

data class Hadirin(val id: Int?, val name: String, val sub: String?, val at: String?)

data class LapTanggal(val date: String, val manual: Int?, val jemaat: List<Hadirin>, val tamu: List<Hadirin>)

data class LapJemaat(val id: Int, val name: String, val code: String?, val region: String?, val hadir: Int, val pct: Int)

// ---------------- Jemaat ----------------

data class MemberRow(
    val id: Int, val code: String?, val name: String, val alias: String?, val kk: String?, val kepala: String?,
    val isHead: Boolean, val region: String?, val status: String?, val pasif: Boolean,
) {
    companion object {
        fun from(o: JSONObject) = MemberRow(
            o.getInt("id"), o.str("code"), o.optString("name"), o.str("alias"), o.str("kk"), o.str("kepala"),
            o.optBoolean("is_head"), o.str("region"), o.str("status"), o.optBoolean("pasif"),
        )
    }
}

/** Satu KK pada daftar jemaat per keluarga. */
data class FamilyGroup(val id: Int, val code: String?, val region: String?, val address: String?, val members: List<FamilyGroupMember>) {
    companion object {
        fun from(o: JSONObject) = FamilyGroup(
            o.getInt("id"), o.str("code"), o.str("region"), o.str("address"),
            o.optJSONArray("members").objects().map {
                FamilyGroupMember(it.getInt("id"), it.str("code"), it.optString("name"), it.optBoolean("is_head"),
                    it.str("relation"), if (it.isNull("age")) null else it.optInt("age"), it.optBoolean("pasif"))
            },
        )
    }
}

data class FamilyGroupMember(val id: Int, val code: String?, val name: String, val isHead: Boolean, val relation: String?, val age: Int?, val pasif: Boolean)

data class FamilyMember(val id: Int, val name: String, val age: Int?, val relation: String?, val isHead: Boolean)

data class FamilyInfo(
    val id: Int, val code: String?, val address: String?, val region: String?, val headId: Int?,
    val bisaUbah: Boolean, val members: List<FamilyMember>, val regionId: String? = null,
)

/** Link formulir pemutakhiran data untuk satu KK. */
data class LinkPemutakhiran(
    val url: String, val pesan: String, val waUrl: String, val nomor: String?,
    val status: String, val diisi: String?, val berlaku: String,
) {
    companion object {
        fun from(o: JSONObject) = LinkPemutakhiran(
            o.optString("url"), o.optString("pesan"), o.optString("wa_url"), o.str("nomor"),
            o.optString("status"), o.str("diisi"), o.optString("berlaku"),
        )
    }
}

/** Satu baris riwayat KK: pindah/pecah/gabung KK atau jadi kepala. */
data class RiwayatKk(val date: String?, val jenis: String, val ringkasan: String, val catatan: String?, val oleh: String?)

data class Kedatangan(val date: String, val ibadah: String?, val kebaktian: String?, val at: String?)

/** Isian form edit jemaat (nilai asli dari server). kk null = alamat KK tidak boleh diubah. */
data class MemberEdit(
    val name: String = "",
    val alias: String = "",
    val gender: String? = null,
    val birthDate: String? = null,
    val phone: String = "",
    val status: String = "simpatisan",
    val aktif: Boolean = true,
    val relation: String? = null,
    val isHead: Boolean = false,
    val kkAddress: String? = null,
    val kkRegionId: String? = null,
    val bisaUbahKk: Boolean = false,
) {
    companion object {
        fun from(o: JSONObject): MemberEdit {
            val kk = o.optJSONObject("kk")
            return MemberEdit(
                name = o.optString("name"), alias = o.str("alias").orEmpty(), gender = o.str("gender"),
                birthDate = o.str("birth_date"), phone = o.str("phone").orEmpty(),
                status = o.str("membership_status") ?: "simpatisan", aktif = o.str("activity_status") != "pasif",
                relation = o.str("family_relation"), isHead = o.optBoolean("is_head"),
                kkAddress = kk?.str("address"), kkRegionId = kk?.let { if (it.isNull("region_id")) null else it.optInt("region_id").toString() },
                bisaUbahKk = kk != null,
            )
        }
    }
}

data class MemberDetail(
    val id: Int, val code: String?, val name: String, val alias: String?, val gender: String?, val birthDate: String?,
    val age: Int?, val phone: String?, val status: String?, val pasif: Boolean, val relation: String?,
    val family: FamilyInfo?, val hadir: Int, val dari: Int, val terakhir: String?, val riwayat: List<Kedatangan>,
    /** null = tidak boleh mengubah data jemaat ini. */
    val edit: MemberEdit?,
    val riwayatKk: List<RiwayatKk> = emptyList(),
) {
    companion object {
        fun from(o: JSONObject): MemberDetail {
            val f = o.optJSONObject("family")
            val r = o.optJSONObject("ringkas")
            return MemberDetail(
                id = o.getInt("id"), code = o.str("code"), name = o.optString("name"), alias = o.str("alias"),
                gender = o.str("gender"), birthDate = o.str("birth_date"), age = if (o.isNull("age")) null else o.optInt("age"),
                phone = o.str("phone"), status = o.str("status"), pasif = o.optBoolean("pasif"), relation = o.str("relation"),
                family = f?.let {
                    FamilyInfo(
                        it.getInt("id"), it.str("code"), it.str("address"), it.str("region"),
                        if (it.isNull("head_id")) null else it.optInt("head_id"), it.optBoolean("bisa_ubah"),
                        it.optJSONArray("members").objects().map { m ->
                            FamilyMember(m.getInt("id"), m.optString("name"), if (m.isNull("age")) null else m.optInt("age"), m.str("relation"), m.optBoolean("is_head"))
                        },
                        regionId = if (it.isNull("region_id")) null else it.optInt("region_id").toString(),
                    )
                },
                hadir = r?.optInt("hadir") ?: 0, dari = r?.optInt("dari") ?: 0, terakhir = r?.str("terakhir"),
                riwayat = o.optJSONArray("riwayat").objects().map { Kedatangan(it.optString("date"), it.str("ibadah"), it.str("kebaktian"), it.str("at")) },
                edit = o.optJSONObject("edit")?.let(MemberEdit::from),
                riwayatKk = o.optJSONArray("riwayat_kk").objects().map {
                    RiwayatKk(it.str("date"), it.optString("jenis"), it.optString("ringkasan"), it.str("catatan"), it.str("oleh"))
                },
            )
        }
    }
}

/** Hasil pencarian KK untuk menggabungkan jemaat baru. */
data class FamilyFound(val id: Int, val code: String?, val kepala: String?, val region: String?, val anggota: Int)

/** Isian form jemaat baru. familyId null = KK baru (jemaat ini jadi kepala). */
data class MemberForm(
    val name: String = "",
    val gender: String? = null,
    val birthDate: String? = null,
    val phone: String = "",
    val status: String = "simpatisan",
    val family: FamilyFound? = null,
    val relation: String? = null,
    val address: String = "",
    val regionId: String? = null,
)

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
    /** Langsung dimasukkan ke data jemaat (simpatisan, KK baru). */
    val jadikanJemaat: Boolean = false,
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

/** [{key, label}] menjadi pasangan (key, label). */
fun JSONArray?.pairs(): List<Pair<String, String>> = objects().map { it.optString("key") to it.optString("label") }

fun JSONArray?.strings(): List<String> = if (this == null) emptyList() else (0 until length()).map { getString(it) }

/** {member_id: waktu} dari JSON. Laravel mengirim [] (array kosong) bila tidak ada isinya. */
fun JSONObject.presentMap(name: String): Map<Int, String> {
    val o = optJSONObject(name) ?: return emptyMap()
    return o.keys().asSequence().associate { it.toInt() to o.optString(it) }
}

/** Jemaat yang perlu diperhatikan (absen beberapa Minggu berturut-turut). */
data class PerhatianRow(val id: Int, val name: String, val code: String?, val region: String?, val reason: String, val lastSeen: String?)

/** Jemaat yang berulang tahun minggu ini. */
data class UltahRow(val id: Int, val name: String, val region: String?, val date: String, val umur: Int, val hariIni: Boolean, val waUrl: String? = null, val nomor: String? = null)
