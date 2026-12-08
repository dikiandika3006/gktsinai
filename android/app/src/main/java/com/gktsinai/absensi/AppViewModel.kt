package com.gktsinai.absensi

import android.app.Application
import android.os.Build
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.gktsinai.absensi.data.ActivityTypeItem
import com.gktsinai.absensi.data.Api
import com.gktsinai.absensi.data.ApiException
import com.gktsinai.absensi.data.GuestForm
import com.gktsinai.absensi.data.GuestFound
import com.gktsinai.absensi.data.GuestItem
import com.gktsinai.absensi.data.Member
import com.gktsinai.absensi.data.PendingOp
import com.gktsinai.absensi.data.Profile
import com.gktsinai.absensi.data.SessionInfo
import com.gktsinai.absensi.data.Store
import com.gktsinai.absensi.data.objects
import com.gktsinai.absensi.data.presentMap
import com.gktsinai.absensi.data.str
import kotlinx.coroutines.Job
import kotlinx.coroutines.channels.Channel
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.withTimeoutOrNull
import org.json.JSONArray
import org.json.JSONObject
import java.time.OffsetDateTime

sealed interface Screen {
    data object Login : Screen
    data object Home : Screen
    data object Absen : Screen
}

/** Menu bawah. */
enum class Tab { Absen, Laporan, Jemaat, Pengaturan }

data class AbsenState(
    val info: SessionInfo,
    val loading: Boolean = true,
    val members: List<Member> = emptyList(),
    /** Hadir di sesi ini: data server + centang lokal yang belum terkirim. {member_id: waktu} */
    val present: Map<Int, String> = emptyMap(),
    /** Sudah hadir di kebaktian lain hari yang sama: {member_id: "KU I"}. */
    val others: Map<Int, String> = emptyMap(),
    val guests: List<GuestItem> = emptyList(),
    val pending: Int = 0,
    val online: Boolean = true,
    val manualCount: Int? = null,
)

sealed interface ScanResult {
    data class Ok(val name: String) : ScanResult
    data class Already(val name: String, val at: String?) : ScanResult
    data class Other(val name: String, val kebaktian: String) : ScanResult
    data class Unknown(val code: String) : ScanResult
}

class AppViewModel(app: Application) : AndroidViewModel(app) {
    val store = Store(app)
    private val api = Api(store)

    var screen by mutableStateOf<Screen>(if (store.token != null && store.profileJson != null) Screen.Home else Screen.Login)
        private set
    var profile by mutableStateOf(store.profileJson?.let(Profile::from))
        private set
    var absen by mutableStateOf<AbsenState?>(null)
        private set
    var busy by mutableStateOf(false)
        private set

    /** Pesan singkat untuk snackbar. */
    val messages = MutableSharedFlow<String>(extraBufferCapacity = 8)

    private var queue = mutableListOf<PendingOp>()
    private var serverPresent = mutableMapOf<Int, String>()
    private var syncJob: Job? = null
    private val kick = Channel<Unit>(Channel.CONFLATED)
    private var lastPull = 0L

    init {
        if (screen == Screen.Home) {
            refreshProfile(silent = true)
        }
    }

    private fun say(msg: String?) {
        msg?.let { messages.tryEmit(it) }
    }

    // ---------------- Login ----------------

    fun login(server: String, username: String, password: String, ingat: Boolean = true) = viewModelScope.launch {
        if (username.isBlank() || password.isBlank()) return@launch say("Isi username dan password.")
        busy = true
        try {
            store.server = server.ifBlank { BuildConfig.DEFAULT_SERVER }
            store.token = null
            val o = api.post(
                "login",
                JSONObject().put("username", username.trim()).put("password", password).put("device", "${Build.MANUFACTURER} ${Build.MODEL}"),
            )
            store.token = o.getString("token")
            store.profileJson = o
            store.lastUsername = username.trim()
            store.ingatSaya = ingat
            store.savedPassword = if (ingat) password else null
            profile = Profile.from(o)
            screen = Screen.Home
            flushAllQueues()
        } catch (e: ApiException) {
            say(e.message)
        } finally {
            busy = false
        }
    }

    fun refreshProfile(silent: Boolean = false) = viewModelScope.launch {
        try {
            val o = api.get("me")
            store.profileJson = o
            profile = Profile.from(o)
            flushAllQueues()
            if (!silent) say("Data diperbarui.")
        } catch (e: ApiException) {
            if (e.code == 401) forceLogout() else if (!silent) say(e.message)
        }
    }

    /** Ganti password; true bila berhasil. Password tersimpan ("Ingat saya") ikut diperbarui. */
    suspend fun gantiPassword(lama: String, baru: String, ulang: String): Boolean {
        val ok = fetch {
            api.post("password", JSONObject().put("current_password", lama).put("password", baru).put("password_confirmation", ulang))
        } != null
        if (ok) {
            if (store.ingatSaya && store.savedPassword != null) store.savedPassword = baru
            say("Password berhasil diganti.")
        }
        return ok
    }

    fun logout() = viewModelScope.launch {
        runCatching { api.post("logout") }
        syncJob?.cancel()
        store.clearLogin()
        profile = null
        absen = null
        screen = Screen.Login
        tab = Tab.Absen
        memberStack = emptyList()
        editing = null
        addingMember = false
    }

    private fun forceLogout() {
        syncJob?.cancel()
        store.clearLogin()
        profile = null
        absen = null
        screen = Screen.Login
        tab = Tab.Absen
        memberStack = emptyList()
        editing = null
        addingMember = false
        say("Sesi login berakhir, silakan masuk lagi.")
    }

    // ---------------- Buka sesi ----------------

    fun openSession(type: ActivityTypeItem, date: String, kebaktian: String?) = viewModelScope.launch {
        val keb = if (type.umum) kebaktian else null
        busy = true
        try {
            val body = JSONObject().put("activity_type_id", type.id).put("date", date)
            keb?.let { body.put("kebaktian", it) }
            val o = api.post("sesi", body)
            val info = SessionInfo(
                id = o.getInt("id"),
                title = type.name + (keb?.let { " $it" } ?: ""),
                date = date,
                countOnly = o.optBoolean("count_only"),
                manualCount = if (o.isNull("manual_count")) null else o.optInt("manual_count"),
                guestUrl = o.str("guest_url"),
            )
            store.lastTypeId = type.id
            store.lastKebaktian = keb
            startAbsen(info)
        } catch (e: ApiException) {
            if (e.code == 401) forceLogout() else say(e.message)
        } finally {
            busy = false
        }
    }

    private fun startAbsen(info: SessionInfo) {
        syncJob?.cancel()
        queue = store.readQueue(info.id).toMutableList()
        serverPresent = mutableMapOf()
        lastPull = 0L
        val cached = store.readData(info.id)
        absen = AbsenState(info, loading = cached == null, manualCount = info.manualCount, pending = queue.size)
        cached?.let { applyData(it) }
        screen = Screen.Absen
        syncJob = viewModelScope.launch {
            loadFull()
            while (isActive) {
                if (queue.isNotEmpty()) push()
                if (System.currentTimeMillis() - lastPull >= 10_000) pull()
                withTimeoutOrNull(if (queue.isEmpty()) 10_000L else 3_000L) { kick.receive() }
            }
        }
    }

    fun closeAbsen() {
        syncJob?.cancel()
        val id = absen?.info?.id
        // Centang yang belum terkirim tetap dicoba dikirim setelah layar ditutup.
        if (id != null && queue.isNotEmpty()) {
            val sisa = queue.toList()
            viewModelScope.launch { flushQueue(id, sisa) }
        }
        absen = null
        screen = Screen.Home
    }

    fun reload() = viewModelScope.launch { loadFull(); if (absen?.online == true) say("Daftar diperbarui.") }

    // ---------------- Centang ----------------

    /** @return true bila status berubah (untuk getar). */
    fun toggle(m: Member): Boolean {
        val st = absen ?: return false
        val undo = st.present.containsKey(m.id)
        if (!undo && st.others.containsKey(m.id)) {
            say("${m.name} sudah hadir di ${st.others[m.id]}.")
            return false
        }
        queue.add(PendingOp(m.id, OffsetDateTime.now().toString(), undo))
        store.writeQueue(st.info.id, queue)
        absen = st.copy(present = overlay(), pending = queue.size)
        kick.trySend(Unit)
        return true
    }

    /** Centang semua anggota keluarga yang belum hadir. @return jumlah yang dicentang. */
    fun checkAll(members: List<Member>): Int {
        val st = absen ?: return 0
        val now = OffsetDateTime.now().toString()
        val baru = members.filter { !st.present.containsKey(it.id) && !st.others.containsKey(it.id) }
        if (baru.isEmpty()) return 0
        baru.forEach { queue.add(PendingOp(it.id, now, false)) }
        store.writeQueue(st.info.id, queue)
        absen = st.copy(present = overlay(), pending = queue.size)
        kick.trySend(Unit)
        return baru.size
    }

    /**
     * Hasil pindai kartu QR. Isi QR = kode jemaat (mis. SIB0012) atau kode KK (seluruh keluarga dicentang).
     * Pindai tidak pernah membatalkan centang, jadi aman bila kartu terpindai dua kali.
     */
    fun scan(raw: String): ScanResult {
        val st = absen ?: return ScanResult.Unknown(raw)
        val code = raw.trim().substringAfterLast('/').uppercase()
        st.members.firstOrNull { it.code?.uppercase() == code }?.let { m ->
            st.present[m.id]?.let { return ScanResult.Already(m.name, it) }
            st.others[m.id]?.let { return ScanResult.Other(m.name, it) }
            toggle(m)
            return ScanResult.Ok(m.name)
        }
        val keluarga = st.members.filter { it.familyCode?.uppercase() == code }
        if (keluarga.isNotEmpty()) {
            val n = checkAll(keluarga)
            val kepala = keluarga.first().familyHead ?: code
            return if (n > 0) ScanResult.Ok("Keluarga $kepala ($n orang)") else ScanResult.Already("Keluarga $kepala", null)
        }
        return ScanResult.Unknown(raw)
    }

    // ---------------- Tamu ----------------

    suspend fun searchGuests(q: String): List<GuestFound> = try {
        val arr = api.getArray("tamu?q=" + java.net.URLEncoder.encode(q, "UTF-8"))
        arr.objects().map { GuestFound(it.getInt("id"), it.optString("name"), it.str("city"), it.str("phone"), it.optInt("visits")) }
    } catch (e: ApiException) {
        handle(e)
        emptyList()
    }

    /** @return true bila berhasil (layar tamu ditutup). */
    suspend fun addGuest(existingId: Int?, form: GuestForm?): Boolean {
        val st = absen ?: return false
        busy = true
        return try {
            val body = JSONObject()
            if (existingId != null) {
                body.put("guest_id", existingId)
            } else if (form != null) {
                body.put("name", form.name.trim())
                    .put("consent_contact", form.consent)
                form.phone.trim().takeIf { it.isNotEmpty() }?.let { body.put("phone", it) }
                form.city.trim().takeIf { it.isNotEmpty() }?.let { body.put("city", it) }
                form.cameWith.trim().takeIf { it.isNotEmpty() }?.let { body.put("came_with", it) }
                form.originChurch.trim().takeIf { it.isNotEmpty() }?.let { body.put("origin_church", it) }
                form.source?.let { body.put("source", it) }
                if (form.jadikanJemaat) body.put("jadikan_jemaat", true)
            }
            val o = api.post("sesi/${st.info.id}/tamu", body)
            val nama = o.optString("name")
            val kode = o.str("member_code")
            if (kode != null) {
                say("$nama tercatat hadir dan masuk data jemaat ($kode).")
                memberVersion++
                loadFull() // jemaat baru perlu ikut di daftar absen
            } else {
                say(if (o.optBoolean("baru")) "Tamu baru $nama tercatat hadir." else "$nama tercatat hadir (kunjungan ulang).")
                pull()
            }
            true
        } catch (e: ApiException) {
            handle(e)
            if (e.code == 0) say("Tamu perlu koneksi internet. Coba lagi saat online.")
            false
        } finally {
            busy = false
        }
    }

    fun saveCount(n: Int) = viewModelScope.launch {
        val st = absen ?: return@launch
        busy = true
        try {
            api.post("sesi/${st.info.id}/jumlah", JSONObject().put("manual_count", n))
            absen = absen?.copy(manualCount = n)
            say("Jumlah hadir disimpan.")
        } catch (e: ApiException) {
            handle(e)
        } finally {
            busy = false
        }
    }

    fun removeGuest(g: GuestItem) = viewModelScope.launch {
        val st = absen ?: return@launch
        val id = g.id ?: return@launch
        try {
            api.delete("sesi/${st.info.id}/tamu/$id")
            say("Tamu ${g.name} dihapus dari sesi.")
            pull()
        } catch (e: ApiException) {
            handle(e)
        }
    }

    // ---------------- Menu bawah: Laporan & Jemaat ----------------

    var tab by mutableStateOf(Tab.Absen)

    /** Layar detail jemaat yang sedang dibuka (di atas menu). */
    var memberStack by mutableStateOf(listOf<Int>())
        private set

    fun openMember(id: Int) { memberStack = memberStack + id }

    fun closeMember() { memberStack = memberStack.dropLast(1) }

    var addingMember by mutableStateOf(false)
    /** Jemaat baru (KK baru) dari HP: setelah tersimpan, langsung tawarkan kirim link update data ke keluarganya. */
    var tawarLinkUntuk by mutableStateOf<Int?>(null)

    /** Naik setiap ada perubahan data jemaat, agar daftar dimuat ulang. */
    var memberVersion by mutableStateOf(0)
        private set

    /** Panggil API untuk layar non-absen: error ditampilkan sebagai pesan, hasil null. */
    private suspend fun <T> fetch(block: suspend () -> T): T? = try {
        block()
    } catch (e: ApiException) {
        if (e.code == 401) forceLogout() else say(e.message)
        null
    } catch (e: org.json.JSONException) {
        say("Data dari server tidak terbaca.")
        null
    }

    private fun q(vararg p: Pair<String, Any?>): String =
        p.filter { it.second != null && it.second.toString().isNotBlank() }
            .joinToString("&") { it.first + "=" + java.net.URLEncoder.encode(it.second.toString(), "UTF-8") }

    /** Laporan Ibadah Umum per Minggu (KU I + KU II + Gabungan = satu ibadah). */
    suspend fun laporan(dari: String, sampai: String): com.gktsinai.absensi.data.Laporan? = fetch {
        val o = api.get("laporan?" + q("dari" to dari, "sampai" to sampai))
        com.gktsinai.absensi.data.Laporan(o.optJSONArray("minggu").objects().map(com.gktsinai.absensi.data.LapMinggu::from), o.optDouble("rata"), o.optInt("tamu"))
    }

    /** Siapa saja yang hadir Ibadah Umum di satu tanggal. */
    suspend fun laporanTanggal(date: String): com.gktsinai.absensi.data.LapTanggal? = fetch {
        val o = api.get("laporan/tanggal/$date")
        com.gktsinai.absensi.data.LapTanggal(
            date = o.optString("date"),
            manual = if (o.isNull("manual")) null else o.optInt("manual"),
            jemaat = o.optJSONArray("jemaat").objects().map {
                com.gktsinai.absensi.data.Hadirin(it.getInt("id"), it.optString("name"), listOfNotNull(it.str("kebaktian"), it.str("region")).joinToString(" · "), it.str("at"))
            },
            tamu = o.optJSONArray("tamu").objects().map {
                com.gktsinai.absensi.data.Hadirin(null, it.optString("name"), listOfNotNull(it.str("kebaktian"), "Tamu").joinToString(" · "), it.str("at"))
            },
        )
    }

    /** @return (jumlah Minggu, baris per jemaat) */
    suspend fun laporanJemaat(dari: String, sampai: String, cari: String, tertinggi: Boolean): Pair<Int, List<com.gktsinai.absensi.data.LapJemaat>>? = fetch {
        val o = api.get("laporan/jemaat?" + q("dari" to dari, "sampai" to sampai, "q" to cari, "urut" to if (tertinggi) "tinggi" else null))
        o.optInt("n") to o.optJSONArray("rows").objects().map {
            com.gktsinai.absensi.data.LapJemaat(it.getInt("id"), it.optString("name"), it.str("code"), it.str("region"), it.optInt("hadir"), it.optInt("pct"))
        }
    }

    /** @return (baris, masih ada halaman berikutnya) */
    suspend fun members(cari: String, page: Int): Pair<List<com.gktsinai.absensi.data.MemberRow>, Boolean>? = fetch {
        val o = api.get("jemaat?" + q("q" to cari, "page" to page))
        o.optJSONArray("data").objects().map(com.gktsinai.absensi.data.MemberRow::from) to o.optBoolean("next")
    }

    suspend fun keluarga(cari: String, page: Int): Pair<List<com.gktsinai.absensi.data.FamilyGroup>, Boolean>? = fetch {
        val o = api.get("jemaat/keluarga?" + q("q" to cari, "page" to page))
        o.optJSONArray("data").objects().map(com.gktsinai.absensi.data.FamilyGroup::from) to o.optBoolean("next")
    }

    suspend fun member(id: Int):com.gktsinai.absensi.data.MemberDetail? = fetch { com.gktsinai.absensi.data.MemberDetail.from(api.get("jemaat/$id")) }

    suspend fun families(cari: String): List<com.gktsinai.absensi.data.FamilyFound> = fetch {
        api.getArray("kk?" + q("q" to cari)).objects().map {
            com.gktsinai.absensi.data.FamilyFound(it.getInt("id"), it.str("code"), it.str("kepala"), it.str("region"), it.optInt("anggota"))
        }
    }.orEmpty()

    /** @return id jemaat baru, null bila gagal. */
    suspend fun saveMember(f: com.gktsinai.absensi.data.MemberForm): Int? {
        busy = true
        return try {
            fetch {
                val body = JSONObject().put("name", f.name.trim()).put("membership_status", f.status)
                f.gender?.let { body.put("gender", it) }
                f.birthDate?.let { body.put("birth_date", it) }
                f.phone.trim().takeIf { it.isNotEmpty() }?.let { body.put("phone", it) }
                if (f.family != null) {
                    body.put("family_id", f.family.id)
                    f.relation?.let { body.put("family_relation", it) }
                } else {
                    f.address.trim().takeIf { it.isNotEmpty() }?.let { body.put("address", it) }
                    f.regionId?.let { body.put("region_id", it.toInt()) }
                }
                val o = api.post("jemaat", body)
                say("${o.optString("name")} tersimpan sebagai jemaat (${o.optString("code")}).")
                memberVersion++
                o.getInt("id")
            }
        } finally {
            busy = false
        }
    }

    suspend fun perhatian(): List<com.gktsinai.absensi.data.PerhatianRow>? = fetch {
        api.getArray("perhatian").objects().map {
            com.gktsinai.absensi.data.PerhatianRow(it.getInt("id"), it.optString("name"), it.str("code"), it.str("region"), it.optString("reason"), it.str("last_seen"))
        }
    }

    suspend fun ulangTahun(): List<com.gktsinai.absensi.data.UltahRow> = fetch {
        api.getArray("ulang-tahun").objects().map {
            com.gktsinai.absensi.data.UltahRow(it.getInt("id"), it.optString("name"), it.str("region"), it.optString("date"), it.optInt("umur"), it.optBoolean("hari_ini"), it.str("wa_url"), it.str("nomor"))
        }
    }.orEmpty()

    /** Form edit jemaat yang sedang dibuka: (id jemaat, isian awal). */
    var editing by mutableStateOf<Pair<Int, com.gktsinai.absensi.data.MemberEdit>?>(null)

    suspend fun updateMember(id: Int, e: com.gktsinai.absensi.data.MemberEdit): Boolean {
        busy = true
        return try {
            fetch {
                val body = JSONObject()
                    .put("name", e.name.trim())
                    .put("alias", e.alias.trim().ifEmpty { JSONObject.NULL })
                    .put("gender", e.gender ?: JSONObject.NULL)
                    .put("birth_date", e.birthDate ?: JSONObject.NULL)
                    .put("phone", e.phone.trim().ifEmpty { JSONObject.NULL })
                    .put("membership_status", e.status)
                    .put("activity_status", if (e.aktif) "aktif" else "pasif")
                if (!e.isHead) body.put("family_relation", e.relation ?: JSONObject.NULL)
                if (e.bisaUbahKk) {
                    body.put("kk_address", e.kkAddress?.trim()?.ifEmpty { null } ?: JSONObject.NULL)
                    body.put("kk_region_id", e.kkRegionId?.toInt() ?: JSONObject.NULL)
                }
                val o = api.put("jemaat/$id", body)
                say("Data ${o.optString("name")} disimpan.")
                memberVersion++
                true
            } ?: false
        } finally {
            busy = false
        }
    }

    suspend fun setHead(familyId: Int, memberId: Int, hubunganLama: String?): Boolean {
        busy = true
        return try {
            fetch {
                val body = JSONObject().put("member_id", memberId)
                hubunganLama?.let { body.put("hubungan_lama", it) }
                val o = api.post("kk/$familyId/kepala", body)
                say("${o.optString("name")} sekarang kepala keluarga.")
                memberVersion++
                true
            } ?: false
        } finally {
            busy = false
        }
    }

    /** Link formulir pemutakhiran data KK (dipakai ulang bila masih aktif) untuk dibagikan lewat WA. */
    suspend fun linkPemutakhiran(familyId: Int): com.gktsinai.absensi.data.LinkPemutakhiran? {
        busy = true
        return try {
            fetch { com.gktsinai.absensi.data.LinkPemutakhiran.from(api.post("kk/$familyId/pemutakhiran")) }
        } finally {
            busy = false
        }
    }

    /** Kirim aksi KK (pindah/pecah/gabung); tampilkan hasil + catatan server. */
    private suspend fun aksiKk(path: String, body: JSONObject, pesan: (JSONObject) -> String): Boolean {
        busy = true
        return try {
            fetch {
                val o = api.post(path, body)
                val catatan = o.optJSONArray("catatan")?.let { a -> (0 until a.length()).map { a.optString(it) } }.orEmpty()
                say((listOf(pesan(o)) + catatan).joinToString("\n"))
                memberVersion++
                true
            } ?: false
        } finally {
            busy = false
        }
    }

    /** Pindah jemaat ke KK lain (familyId) atau KK baru (familyId null, dia jadi kepala). */
    suspend fun pindahKk(
        memberId: Int, familyId: Int?, relation: String?, jadiKepala: Boolean, kepalaPengganti: Int?,
        address: String?, regionId: String?, catatan: String,
    ): Boolean {
        val b = JSONObject().put("jadi_kepala", jadiKepala)
        familyId?.let { b.put("family_id", it) }
        relation?.let { b.put("family_relation", it) }
        kepalaPengganti?.let { b.put("kepala_pengganti", it) }
        address?.trim()?.takeIf { it.isNotEmpty() }?.let { b.put("address", it) }
        regionId?.let { b.put("region_id", it.toInt()) }
        catatan.trim().takeIf { it.isNotEmpty() }?.let { b.put("catatan", it) }
        return aksiKk("jemaat/$memberId/pindah-kk", b) { "Pindah ke ${it.optString("code")}." }
    }

    /** Pecah KK: anggota terpilih membentuk KK baru dengan kepalaId sebagai kepala. */
    suspend fun pecahKk(
        familyId: Int, memberIds: List<Int>, kepalaId: Int, kepalaPengganti: Int?,
        address: String?, regionId: String?, catatan: String,
    ): Boolean {
        val b = JSONObject().put("member_ids", JSONArray(memberIds)).put("kepala_id", kepalaId)
        kepalaPengganti?.let { b.put("kepala_pengganti", it) }
        address?.trim()?.takeIf { it.isNotEmpty() }?.let { b.put("address", it) }
        regionId?.let { b.put("region_id", it.toInt()) }
        catatan.trim().takeIf { it.isNotEmpty() }?.let { b.put("catatan", it) }
        return aksiKk("kk/$familyId/pecah", b) { "KK baru dibuat: ${it.optString("code")}." }
    }

    /** Gabung KK familyId ke tujuanId; KK asal dihapus. */
    suspend fun gabungKk(familyId: Int, tujuanId: Int, hubunganKepala: String?, catatan: String): Boolean {
        val b = JSONObject().put("tujuan_id", tujuanId)
        hubunganKepala?.let { b.put("hubungan_kepala", it) }
        catatan.trim().takeIf { it.isNotEmpty() }?.let { b.put("catatan", it) }
        return aksiKk("kk/$familyId/gabung", b) { "Digabung ke ${it.optString("code")}." }
    }

    // ---------------- Sinkronisasi ----------------

    private suspend fun loadFull() {
        val id = absen?.info?.id ?: return
        try {
            val o = api.get("sesi/$id/data")
            store.writeData(id, o)
            if (absen?.info?.id == id) applyData(o)
            lastPull = System.currentTimeMillis()
        } catch (e: ApiException) {
            handle(e)
            absen = absen?.copy(loading = false)
        }
    }

    private suspend fun pull() {
        val id = absen?.info?.id ?: return
        try {
            val o = api.get("sesi/$id/hadir")
            if (absen?.info?.id == id) applyPresent(o)
            lastPull = System.currentTimeMillis()
        } catch (e: ApiException) {
            handle(e)
            lastPull = System.currentTimeMillis()
        }
    }

    private suspend fun push() {
        val id = absen?.info?.id ?: return
        val batch = queue.toList()
        try {
            api.post("sesi/$id/sync", JSONObject().put("items", JSONArray(batch.map { it.toJson() })))
            if (absen?.info?.id != id) return
            repeat(batch.size) { queue.removeAt(0) }
            store.writeQueue(id, queue)
            batch.forEach { if (it.undo) serverPresent.remove(it.memberId) else serverPresent[it.memberId] = it.at }
            absen = absen?.copy(present = overlay(), pending = queue.size, online = true)
        } catch (e: ApiException) {
            handle(e)
        }
    }

    private suspend fun flushQueue(id: Int, ops: List<PendingOp>): Boolean = try {
        api.post("sesi/$id/sync", JSONObject().put("items", JSONArray(ops.map { it.toJson() })))
        val sisa = store.readQueue(id).drop(ops.size)
        store.writeQueue(id, sisa)
        true
    } catch (e: ApiException) {
        false
    }

    /** Kirim antrean sesi lain yang tertinggal (mis. aplikasi ditutup saat offline). */
    private fun flushAllQueues() = viewModelScope.launch {
        store.queuedSessions().filter { it != absen?.info?.id }.forEach { id ->
            val ops = store.readQueue(id)
            if (ops.isNotEmpty()) flushQueue(id, ops)
        }
    }

    private fun handle(e: ApiException) {
        when (e.code) {
            401 -> forceLogout()
            0 -> absen = absen?.copy(online = false)
            else -> {
                absen = absen?.copy(online = true)
                say(e.message)
            }
        }
    }

    private fun applyData(o: JSONObject) {
        val members = o.optJSONArray("members").objects().map(Member::from)
        absen = absen?.copy(members = members, loading = false)
        applyPresent(o)
    }

    private fun applyPresent(o: JSONObject) {
        serverPresent = o.presentMap("present").toMutableMap()
        val others = mutableMapOf<Int, String>()
        o.optJSONArray("others").objects().forEach { k ->
            val label = k.optString("kebaktian")
            k.presentMap("present").keys.forEach { others[it] = label }
        }
        val guests = o.optJSONArray("guests").objects().map { GuestItem(if (it.isNull("id")) null else it.optInt("id"), it.optString("name"), it.str("at")) }
        val st = absen ?: return
        absen = st.copy(
            present = overlay(),
            others = others,
            guests = guests,
            pending = queue.size,
            online = true,
            manualCount = if (o.has("manual_count")) (if (o.isNull("manual_count")) null else o.optInt("manual_count")) else st.manualCount,
        )
    }

    private fun overlay(): Map<Int, String> {
        val m = serverPresent.toMutableMap()
        queue.forEach { if (it.undo) m.remove(it.memberId) else m[it.memberId] = it.at }
        return m
    }
}
