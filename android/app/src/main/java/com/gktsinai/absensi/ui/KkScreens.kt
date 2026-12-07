package com.gktsinai.absensi.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.Button
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SegmentedButton
import androidx.compose.material3.SegmentedButtonDefaults
import androidx.compose.material3.SingleChoiceSegmentedButtonRow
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.data.FamilyFound
import com.gktsinai.absensi.data.FamilyInfo
import com.gktsinai.absensi.data.FamilyMember
import com.gktsinai.absensi.data.MemberDetail
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

enum class AksiKk(val judul: String) { Pindah("Pindah KK"), Pecah("Pecah KK"), Gabung("Gabung KK") }

/** Form pindah / pecah / gabung KK, dibuka dari kartu keluarga di detail jemaat. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
fun KkAksiScreen(vm: AppViewModel, m: MemberDetail, f: FamilyInfo, aksi: AksiKk, onClose: () -> Unit, snackbar: @Composable () -> Unit) {
    BackHandler(onBack = onClose)
    val scope = rememberCoroutineScope()
    val p = vm.profile
    val lain = f.members.filter { it.id != m.id }
    val kepalaSekarang = f.members.firstOrNull { it.isHead }

    // Isian bersama
    var tujuan by remember { mutableStateOf<FamilyFound?>(null) }
    var kkBaru by remember { mutableStateOf(aksi == AksiKk.Pecah) }
    var address by remember { mutableStateOf(f.address.orEmpty()) }
    var regionId by remember { mutableStateOf(f.regionId) }
    var catatan by remember { mutableStateOf("") }
    // Pindah
    var relation by remember { mutableStateOf<String?>(null) }
    var jadiKepala by remember { mutableStateOf(false) }
    // Pecah
    var dipilih by remember { mutableStateOf(setOf(m.id)) }
    var kepalaBaru by remember { mutableStateOf<Int?>(m.id) }
    // Kepala pengganti untuk KK lama (bila kepala ikut keluar)
    var pengganti by remember { mutableStateOf(tebakPengganti(f.members.filter { !it.isHead })?.id) }
    // Gabung
    var hubunganKepala by remember { mutableStateOf("lainnya") }

    val keluar: Set<Int> = when (aksi) {
        AksiKk.Pindah -> setOf(m.id)
        AksiKk.Pecah -> dipilih
        AksiKk.Gabung -> emptySet()
    }
    val sisa = f.members.filter { it.id !in keluar }
    val kepalaIkutKeluar = kepalaSekarang != null && kepalaSekarang.id in keluar && sisa.isNotEmpty()
    // Pilihan yang tidak lagi valid (anggota dicentang/dilepas) diganti tebakan otomatis.
    val penggantiOk = pengganti?.takeIf { id -> sisa.any { it.id == id } } ?: tebakPengganti(sisa)?.id
    val kepalaBaruOk = kepalaBaru?.takeIf { it in dipilih } ?: f.members.firstOrNull { it.id in dipilih }?.id

    val valid = when (aksi) {
        AksiKk.Pindah -> kkBaru || (tujuan != null && (jadiKepala || relation != null))
        AksiKk.Pecah -> dipilih.isNotEmpty() && sisa.isNotEmpty() && kepalaBaruOk != null
        AksiKk.Gabung -> tujuan != null
    }

    fun kirim() = scope.launch {
        val pg = if (kepalaIkutKeluar) penggantiOk else null
        val ok = when (aksi) {
            AksiKk.Pindah -> vm.pindahKk(
                m.id, if (kkBaru) null else tujuan?.id, relation, jadiKepala && !kkBaru, pg,
                if (kkBaru) address else null, if (kkBaru) regionId else null, catatan,
            )
            AksiKk.Pecah -> vm.pecahKk(f.id, dipilih.toList(), kepalaBaruOk!!, pg, address, regionId, catatan)
            AksiKk.Gabung -> vm.gabungKk(f.id, tujuan!!.id, if (kepalaSekarang != null) hubunganKepala else null, catatan)
        }
        if (ok) onClose()
    }

    Scaffold(
        snackbarHost = snackbar,
        topBar = { GktTopBar(aksi.judul, "${f.code.orEmpty()} · ${kepalaSekarang?.name ?: m.name}", onBack = onClose) },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            when (aksi) {
                AksiKk.Pindah -> {
                    Text("Pindahkan ${m.name} dari ${f.code.orEmpty()}.", style = MaterialTheme.typography.bodyMedium)
                    SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                        SegmentedButton(selected = !kkBaru, onClick = { kkBaru = false }, shape = SegmentedButtonDefaults.itemShape(0, 2)) { Text("KK yang ada") }
                        SegmentedButton(selected = kkBaru, onClick = { kkBaru = true }, shape = SegmentedButtonDefaults.itemShape(1, 2)) { Text("KK baru") }
                    }
                    if (kkBaru) {
                        Text("${m.name} menjadi kepala KK baru.", style = MaterialTheme.typography.bodySmall, color = Muted)
                        DataKkBaru(vm, address, regionId, { address = it }, { regionId = it })
                    } else {
                        KkPicker(vm, tujuan, f.id) { tujuan = it }
                        if (tujuan != null) {
                            Row(Modifier.fillMaxWidth().clickable { jadiKepala = !jadiKepala }, verticalAlignment = Alignment.CenterVertically) {
                                Checkbox(jadiKepala, { jadiKepala = it })
                                Text("Jadikan kepala di KK tujuan")
                            }
                            if (!jadiKepala) {
                                Text("Hubungan dengan kepala KK tujuan", style = MaterialTheme.typography.labelLarge)
                                PilihChip(p?.hubungan.orEmpty(), relation) { relation = it }
                            } else {
                                Text("Kepala lama di KK tujuan menjadi \"Lainnya\".", style = MaterialTheme.typography.bodySmall, color = Muted)
                            }
                        }
                    }
                }

                AksiKk.Pecah -> {
                    Text("Centang anggota yang keluar dan membentuk KK baru (mis. anak yang menikah beserta pasangan & anaknya). Hubungan keluarga mereka tetap.",
                        style = MaterialTheme.typography.bodyMedium)
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Column(Modifier.padding(vertical = 4.dp)) {
                            f.members.forEach { a ->
                                val on = a.id in dipilih
                                Row(
                                    Modifier.fillMaxWidth().clickable { dipilih = if (on) dipilih - a.id else dipilih + a.id }.padding(end = 12.dp),
                                    verticalAlignment = Alignment.CenterVertically,
                                ) {
                                    Checkbox(on, { dipilih = if (on) dipilih - a.id else dipilih + a.id })
                                    Column(Modifier.weight(1f)) {
                                        Text(a.name)
                                        Text(keterangan(a), style = MaterialTheme.typography.bodySmall, color = Muted)
                                    }
                                }
                            }
                        }
                    }
                    if (sisa.isEmpty()) Text("Jangan pilih semua anggota; minimal satu orang tetap di KK lama.", color = MaterialTheme.colorScheme.error)
                    if (dipilih.isNotEmpty()) {
                        Text("Kepala KK baru", style = MaterialTheme.typography.labelLarge)
                        PilihChip(f.members.filter { it.id in dipilih }.map { it.id.toString() to it.name }, kepalaBaruOk?.toString()) { kepalaBaru = it?.toInt() }
                    }
                    SectionLabel("Data KK baru")
                    DataKkBaru(vm, address, regionId, { address = it }, { regionId = it })
                }

                AksiKk.Gabung -> {
                    Text("Semua anggota ${f.code.orEmpty()} (${f.members.size} orang) dan riwayat visitasinya pindah ke KK tujuan, lalu ${f.code.orEmpty()} dihapus.",
                        style = MaterialTheme.typography.bodyMedium)
                    Text("Cocok untuk data KK dobel, atau orang tua yang ikut tinggal bersama anaknya.", style = MaterialTheme.typography.bodySmall, color = Muted)
                    KkPicker(vm, tujuan, f.id) { tujuan = it }
                    if (kepalaSekarang != null && tujuan != null) {
                        Text("Hubungan ${kepalaSekarang.name} di KK tujuan", style = MaterialTheme.typography.labelLarge)
                        PilihChip(p?.hubungan.orEmpty(), hubunganKepala) { hubunganKepala = it ?: "lainnya" }
                        Text("Bila KK tujuan belum punya kepala, ${kepalaSekarang.name} yang menjadi kepala. Anggota lain tetap dengan hubungannya.",
                            style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                }
            }

            if (kepalaIkutKeluar) {
                Text("Kepala baru untuk ${f.code.orEmpty()} (ditinggal ${kepalaSekarang!!.name})", style = MaterialTheme.typography.labelLarge)
                PilihChip(sisa.map { it.id.toString() to it.name }, penggantiOk?.toString()) { pengganti = it?.toInt() }
            }

            FormField("Keterangan (riwayat KK)", catatan, placeholder = "Mis. menikah, pindah rumah, data dobel") { catatan = it }

            Button(
                onClick = { kirim() }, enabled = valid && !vm.busy,
                modifier = Modifier.fillMaxWidth().height(52.dp).padding(top = 4.dp), shape = RoundedCornerShape(14.dp),
                colors = if (aksi == AksiKk.Gabung) androidx.compose.material3.ButtonDefaults.buttonColors(containerColor = MaterialTheme.colorScheme.error) else androidx.compose.material3.ButtonDefaults.buttonColors(),
            ) {
                if (vm.busy) CircularProgressIndicator(Modifier.size(22.dp), color = Color.White, strokeWidth = 2.dp)
                else Text(when (aksi) { AksiKk.Pindah -> "Pindahkan"; AksiKk.Pecah -> "Buat KK baru"; AksiKk.Gabung -> "Gabungkan & hapus ${f.code.orEmpty()}" },
                    style = MaterialTheme.typography.titleMedium)
            }
        }
    }
}

private fun keterangan(a: FamilyMember) = listOfNotNull(if (a.isHead) "Kepala keluarga" else a.relation, a.age?.let { "$it th" }).joinToString(" · ")

/** Pengganti kepala yang wajar: pasangan, lalu anggota tertua. */
private fun tebakPengganti(sisa: List<FamilyMember>): FamilyMember? =
    sisa.firstOrNull { val r = it.relation?.lowercase().orEmpty(); "istri" in r || "suami" in r } ?: sisa.maxByOrNull { it.age ?: -1 }

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun PilihChip(opsi: List<Pair<String, String>>, terpilih: String?, onPilih: (String?) -> Unit) {
    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        opsi.forEach { (k, label) -> FilterChip(selected = terpilih == k, onClick = { onPilih(k) }, label = { Text(label) }) }
    }
}

@Composable
private fun ColumnScope.DataKkBaru(vm: AppViewModel, address: String, regionId: String?, onAddress: (String) -> Unit, onRegion: (String?) -> Unit) {
    FormField("Alamat rumah", address, singleLine = false) { onAddress(it) }
    val wilayah = vm.profile?.wilayah.orEmpty()
    if (wilayah.isNotEmpty()) {
        Text("Wilayah", style = MaterialTheme.typography.labelLarge)
        PilihChip(wilayah, regionId) { onRegion(if (it == regionId) null else it) }
    }
}

/** Cari dan pilih KK (kode, nama anggota, atau alamat). */
@Composable
private fun KkPicker(vm: AppViewModel, terpilih: FamilyFound?, kecuali: Int, onPilih: (FamilyFound?) -> Unit) {
    var cari by remember { mutableStateOf("") }
    var hasil by remember { mutableStateOf<List<FamilyFound>>(emptyList()) }
    LaunchedEffect(cari) {
        if (cari.trim().length < 2) { hasil = emptyList(); return@LaunchedEffect }
        delay(350)
        hasil = vm.families(cari.trim()).filter { it.id != kecuali }
    }
    if (terpilih != null) {
        OutlinedCard(Modifier.fillMaxWidth()) {
            Row(Modifier.padding(horizontal = 14.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text("${terpilih.code} · ${terpilih.kepala ?: "tanpa kepala"}", fontWeight = FontWeight.SemiBold)
                    Text(listOfNotNull(terpilih.region, "${terpilih.anggota} anggota").joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
                }
                TextButton(onClick = { onPilih(null) }) { Text("Ganti") }
            }
        }
        return
    }
    Text("KK tujuan", style = MaterialTheme.typography.labelLarge)
    OutlinedTextField(
        value = cari, onValueChange = { cari = it }, modifier = Modifier.fillMaxWidth(),
        placeholder = { Text("Cari kode KK, nama anggota, atau alamat") },
        leadingIcon = { Icon(Icons.Filled.Search, null) }, singleLine = true, shape = RoundedCornerShape(14.dp),
        keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Words),
    )
    hasil.forEach { k ->
        OutlinedCard(onClick = { onPilih(k); cari = "" }, modifier = Modifier.fillMaxWidth()) {
            Column(Modifier.padding(horizontal = 14.dp, vertical = 10.dp)) {
                Text("${k.code} · ${k.kepala ?: "tanpa kepala"}", fontWeight = FontWeight.SemiBold)
                Text(listOfNotNull(k.region, "${k.anggota} anggota").joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
            }
        }
    }
    if (cari.trim().length >= 2 && hasil.isEmpty()) Text("KK tidak ditemukan.", color = Muted)
}
