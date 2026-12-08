package com.gktsinai.absensi.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Call
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material.icons.filled.Phone
import androidx.compose.material.icons.filled.Star
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.data.FamilyInfo
import com.gktsinai.absensi.data.FamilyMember
import com.gktsinai.absensi.data.MemberDetail
import kotlinx.coroutines.launch

/** Profil singkat jemaat, susunan keluarga (bisa ganti kepala KK), dan riwayat kedatangan. */
@OptIn(ExperimentalLayoutApi::class)
@Composable
fun MemberDetailScreen(vm: AppViewModel, id: Int, snackbar: @Composable () -> Unit) {
    BackHandler { vm.closeMember() }
    val scope = rememberCoroutineScope()
    var d by remember(id) { mutableStateOf<MemberDetail?>(null) }
    var loading by remember(id) { mutableStateOf(true) }
    var calon by remember { mutableStateOf<FamilyMember?>(null) }

    var aksiKk by remember(id) { mutableStateOf<AksiKk?>(null) }

    LaunchedEffect(id, vm.memberVersion) {
        d = vm.member(id)
        loading = false
    }

    val dk = d
    val fk = dk?.family
    aksiKk?.let { a ->
        if (dk != null && fk != null) {
            KkAksiScreen(vm, dk, fk, a, onClose = { aksiKk = null }, snackbar = snackbar)
            return
        }
    }

    Scaffold(
        snackbarHost = snackbar,
        topBar = {
            GktTopBar(d?.name ?: "Jemaat", d?.code, onBack = { vm.closeMember() }) {
                d?.edit?.let { e ->
                    TextButton(onClick = { vm.editing = id to e }) {
                        Icon(Icons.Filled.Edit, null, tint = androidx.compose.ui.graphics.Color.White, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(6.dp))
                        Text("Ubah", color = androidx.compose.ui.graphics.Color.White, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        },
    ) { pad ->
        val m = d
        if (m == null) {
            Box(Modifier.fillMaxSize().padding(pad), contentAlignment = Alignment.Center) {
                if (loading) CircularProgressIndicator() else Text("Data jemaat tidak bisa dimuat.", color = Muted)
            }
            return@Scaffold
        }
        LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            item {
                OutlinedCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(16.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(m.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f, fill = false))
                            if (m.pasif) {
                                Spacer(Modifier.width(8.dp)); Badge("Pasif", MaterialTheme.colorScheme.surfaceVariant, Muted)
                            }
                        }
                        Spacer(Modifier.size(6.dp))
                        InfoRow("Alias", m.alias)
                        InfoRow("Status", m.status)
                        InfoRow("Kelamin", m.gender)
                        InfoRow("Lahir", m.birthDate?.let { tanggalPanjang(it) + (m.age?.let { a -> " ($a th)" } ?: "") })
                        InfoRow("No. HP", m.phone)
                        m.phone?.let { KontakButtons(it) }
                        InfoRow("Hubungan", m.relation)
                    }
                }
            }
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    StatBox("${m.hadir}/${m.dari}", "Ibadah Umum 3 bln", Modifier.weight(1f))
                    val pct = if (m.dari > 0) m.hadir * 100 / m.dari else 0
                    StatBox("$pct%", "kehadiran", Modifier.weight(1f))
                    StatBox(m.terakhir?.let { tanggalPendek(it).substringAfter(", ") } ?: "-", "terakhir hadir", Modifier.weight(1.3f))
                }
            }
            m.family?.let { f -> item { KeluargaCard(vm, m, f, { aksiKk = it }) { calon = it } } }
            if (m.riwayatKk.isNotEmpty()) {
                item { SectionLabel("Riwayat KK", Modifier.padding(top = 4.dp)) }
                items(m.riwayatKk) { r ->
                    Column(Modifier.fillMaxWidth().padding(vertical = 4.dp)) {
                        Text(r.ringkasan, style = MaterialTheme.typography.bodyLarge)
                        Text(listOfNotNull(r.date?.let { tanggalPendek(it) }, r.catatan, r.oleh?.let { "oleh $it" }).joinToString(" · "),
                            style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                    HorizontalDivider()
                }
            }
            item { SectionLabel("Riwayat kedatangan (${m.riwayat.size})", Modifier.padding(top = 4.dp)) }
            if (m.riwayat.isEmpty()) item { Text("Belum pernah tercatat hadir.", color = Muted) }
            items(m.riwayat) { r ->
                Row(Modifier.fillMaxWidth().padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(tanggalPendek(r.date), style = MaterialTheme.typography.bodyLarge)
                        Text(listOfNotNull(r.ibadah, r.kebaktian).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                    Text(jam(r.at), style = MaterialTheme.typography.bodySmall, color = Muted)
                }
                HorizontalDivider()
            }
        }
    }

    // Konfirmasi ganti kepala keluarga: pilih hubungan kepala lama.
    val f = d?.family
    calon?.let { baru ->
        val lama = f?.members?.firstOrNull { it.isHead }
        val opsi = vm.profile?.hubungan.orEmpty()
        var hubungan by remember(baru.id) { mutableStateOf(tebakHubungan(lama, baru, opsi)) }
        AlertDialog(
            onDismissRequest = { calon = null },
            title = { Text("Jadikan ${baru.name} kepala keluarga?") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (lama != null) {
                        Text("Hubungan ${lama.name} (kepala sekarang) setelah ini:")
                        FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            opsi.forEach { (k, label) -> FilterChip(selected = hubungan == k, onClick = { hubungan = k }, label = { Text(label) }) }
                        }
                    } else {
                        Text("KK ini belum punya kepala keluarga.")
                    }
                }
            },
            confirmButton = {
                TextButton(enabled = !vm.busy, onClick = {
                    scope.launch { if (f != null && vm.setHead(f.id, baru.id, hubungan)) calon = null }
                }) { Text("Jadikan kepala") }
            },
            dismissButton = { TextButton(onClick = { calon = null }) { Text("Batal") } },
        )
    }
}

/** Usulan hubungan kepala lama: pasangan dari kepala baru bila jelas, selain itu "lainnya". */
private fun tebakHubungan(lama: FamilyMember?, baru: FamilyMember, opsi: List<Pair<String, String>>): String? {
    val keys = opsi.map { it.first }
    val r = baru.relation?.lowercase().orEmpty()
    val tebak = when {
        "istri" in r -> "suami"
        "suami" in r -> "istri"
        "anak" in r -> "orang_tua"
        else -> "lainnya"
    }
    return if (lama == null) null else tebak.takeIf { it in keys } ?: keys.lastOrNull()
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun KeluargaCard(vm: AppViewModel, m: MemberDetail, f: FamilyInfo, onAksi: (AksiKk) -> Unit, onJadikanKepala: (FamilyMember) -> Unit) {
    OutlinedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp)) {
            SectionLabel("Keluarga ${f.code.orEmpty()}")
            Spacer(Modifier.size(4.dp))
            InfoRow("Wilayah", f.region ?: "Belum ditentukan")
            InfoRow("Alamat", f.address)
            Spacer(Modifier.size(6.dp))
            if (f.headId == null) Text("Belum ada kepala keluarga.", color = Muted, style = MaterialTheme.typography.bodySmall)
            f.members.forEach { a ->
                HorizontalDivider()
                Row(
                    Modifier.fillMaxWidth().clickable(enabled = a.id != m.id) { vm.openMember(a.id) }.padding(vertical = 8.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column(Modifier.weight(1f)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(a.name, fontWeight = if (a.id == m.id) FontWeight.Bold else FontWeight.Normal)
                            if (a.isHead) {
                                Spacer(Modifier.width(6.dp))
                                Icon(Icons.Filled.Star, null, tint = GktGold, modifier = Modifier.size(16.dp))
                            }
                        }
                        Text(listOfNotNull(if (a.isHead) "Kepala keluarga" else a.relation, a.age?.let { "$it th" }).joinToString(" · "),
                            style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                    if (f.bisaUbah && !a.isHead) {
                        TextButton(onClick = { onJadikanKepala(a) }) { Text("Jadikan kepala") }
                    }
                }
            }
            if (f.bisaUbah && m.edit != null) {
                HorizontalDivider()
                // Satu baris: tombol dibagi rata, teks tidak dibungkus.
                Row(Modifier.fillMaxWidth().padding(top = 8.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    listOfNotNull(AksiKk.Pindah, AksiKk.Pecah.takeIf { f.members.size > 1 }, AksiKk.Gabung).forEach { a ->
                        androidx.compose.material3.OutlinedButton(
                            onClick = { onAksi(a) }, modifier = Modifier.weight(1f),
                            contentPadding = PaddingValues(horizontal = 4.dp, vertical = 8.dp),
                        ) { Text(a.judul, maxLines = 1, softWrap = false, style = MaterialTheme.typography.labelLarge) }
                    }
                }
                KirimLinkPemutakhiran(vm, f.id, m.id)
            }
        }
    }
}

/** Tombol + dialog: kirim link formulir pemutakhiran data ke keluarga lewat WA atau aplikasi lain. */
@Composable
private fun KirimLinkPemutakhiran(vm: AppViewModel, familyId: Int, memberId: Int) {
    val ctx = androidx.compose.ui.platform.LocalContext.current
    val scope = rememberCoroutineScope()
    var link by remember(familyId) { mutableStateOf<com.gktsinai.absensi.data.LinkPemutakhiran?>(null) }
    fun buka(i: android.content.Intent) = runCatching { ctx.startActivity(i) }
    // Baru saja didaftarkan sebagai jemaat baru: langsung buka dialog kirim link.
    androidx.compose.runtime.LaunchedEffect(memberId) {
        if (vm.tawarLinkUntuk == memberId) { vm.tawarLinkUntuk = null; link = vm.linkPemutakhiran(familyId) }
    }

    androidx.compose.material3.Button(
        onClick = { scope.launch { link = vm.linkPemutakhiran(familyId) } },
        enabled = !vm.busy,
        modifier = Modifier.fillMaxWidth().padding(top = 8.dp),
        colors = androidx.compose.material3.ButtonDefaults.buttonColors(containerColor = androidx.compose.ui.graphics.Color(0xFF25D366)),
    ) {
        Icon(Icons.Filled.Phone, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text("Kirim link update data")
    }

    link?.let { l ->
        AlertDialog(
            onDismissRequest = { link = null },
            title = { Text("Link update data keluarga") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    Text("Keluarga membuka link ini dan melengkapi datanya sendiri. Sekretariat memeriksa sebelum data disimpan.",
                        style = MaterialTheme.typography.bodyMedium)
                    InfoRow("Status", l.status + (l.diisi?.let { " (" + tanggalPendek(it.take(10)) + ")" } ?: ""))
                    InfoRow("Kirim ke", l.nomor ?: "Belum ada No. HP — pilih kontak di WhatsApp")
                    InfoRow("Berlaku s.d.", tanggalPanjang(l.berlaku))
                }
            },
            confirmButton = {
                TextButton(onClick = {
                    buka(android.content.Intent(android.content.Intent.ACTION_VIEW, android.net.Uri.parse(l.waUrl)))
                    link = null
                }) { Text("WhatsApp") }
            },
            dismissButton = {
                Row {
                    TextButton(onClick = {
                        val kirim = android.content.Intent(android.content.Intent.ACTION_SEND).setType("text/plain")
                            .putExtra(android.content.Intent.EXTRA_TEXT, l.pesan)
                        buka(android.content.Intent.createChooser(kirim, "Bagikan link update data"))
                        link = null
                    }) { Text("Bagikan…") }
                    TextButton(onClick = { link = null }) { Text("Tutup") }
                }
            },
        )
    }
}

/** Tombol telepon & WhatsApp. Nomor dari server sudah berformat +62…. */
@Composable
private fun KontakButtons(phone: String) {
    val ctx = androidx.compose.ui.platform.LocalContext.current
    val digits = phone.filter(Char::isDigit).let { if (it.startsWith("0")) "62" + it.drop(1) else it }
    fun buka(uri: String) = runCatching {
        ctx.startActivity(android.content.Intent(android.content.Intent.ACTION_VIEW, android.net.Uri.parse(uri)))
    }
    Row(Modifier.fillMaxWidth().padding(top = 8.dp), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
        androidx.compose.material3.OutlinedButton(
            onClick = { runCatching { ctx.startActivity(android.content.Intent(android.content.Intent.ACTION_DIAL, android.net.Uri.parse("tel:+$digits"))) } },
            modifier = Modifier.weight(1f),
        ) {
            Icon(Icons.Filled.Call, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text("Telepon")
        }
        androidx.compose.material3.Button(
            onClick = { buka("https://wa.me/$digits") },
            modifier = Modifier.weight(1f),
            colors = androidx.compose.material3.ButtonDefaults.buttonColors(containerColor = androidx.compose.ui.graphics.Color(0xFF25D366)),
        ) {
            Icon(Icons.Filled.Phone, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)); Text("WhatsApp")
        }
    }
}
