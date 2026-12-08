package com.gktsinai.absensi.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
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
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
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
import androidx.compose.material3.rememberDatePickerState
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
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.data.FamilyFound
import com.gktsinai.absensi.data.MemberForm
import com.gktsinai.absensi.data.MemberRow
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

/** Tambah jemaat: data pokok saja, sisanya bisa dilengkapi di web. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
fun AddMemberScreen(vm: AppViewModel, snackbar: @Composable () -> Unit) {
    val close = { vm.addingMember = false }
    BackHandler(onBack = close)
    val p = vm.profile
    val scope = rememberCoroutineScope()
    var f by remember { mutableStateOf(MemberForm()) }
    var gabung by remember { mutableStateOf(false) }
    var pickDate by remember { mutableStateOf(false) }
    var mirip by remember { mutableStateOf<List<MemberRow>>(emptyList()) }
    var kkCari by remember { mutableStateOf("") }
    var kkHasil by remember { mutableStateOf<List<FamilyFound>>(emptyList()) }

    // Cegah dobel: tampilkan jemaat dengan nama mirip.
    LaunchedEffect(f.name) {
        val n = f.name.trim()
        if (n.length < 3) { mirip = emptyList(); return@LaunchedEffect }
        delay(500)
        mirip = vm.members(n, 1)?.first.orEmpty().take(5)
    }
    LaunchedEffect(kkCari) {
        if (kkCari.trim().length < 2) { kkHasil = emptyList(); return@LaunchedEffect }
        delay(350)
        kkHasil = vm.families(kkCari.trim())
    }

    val valid = f.name.isNotBlank() && (!gabung || f.family != null)

    Scaffold(
        snackbarHost = snackbar,
        topBar = { GktTopBar("Tambah Jemaat", "Data lain bisa dilengkapi di web", onBack = close) },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            FormField("Nama lengkap *", f.name, KeyboardCapitalization.Words) { f = f.copy(name = it) }
            if (mirip.isNotEmpty()) {
                OutlinedCard(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(12.dp)) {
                        Text("Sudah ada jemaat dengan nama mirip:", style = MaterialTheme.typography.labelLarge, color = GktGold)
                        mirip.forEach { m ->
                            Text("• ${m.name}" + listOfNotNull(m.code, m.kk).joinToString(" · ", " (", ")"), style = MaterialTheme.typography.bodySmall)
                        }
                        Text("Pastikan bukan orang yang sama.", style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                }
            }

            SectionLabel("Jenis kelamin")
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                p?.kelamin.orEmpty().forEach { (k, label) ->
                    FilterChip(selected = f.gender == k, onClick = { f = f.copy(gender = if (f.gender == k) null else k) }, label = { Text(label) })
                }
            }

            SectionLabel("Tanggal lahir")
            Row(verticalAlignment = Alignment.CenterVertically) {
                OutlinedCard(onClick = { pickDate = true }, modifier = Modifier.weight(1f)) {
                    Text(f.birthDate?.let { tanggalPanjang(it) } ?: "Pilih tanggal (boleh kosong)", Modifier.padding(14.dp),
                        color = if (f.birthDate == null) Muted else Color.Unspecified)
                }
                if (f.birthDate != null) TextButton(onClick = { f = f.copy(birthDate = null) }) { Text("Hapus") }
            }

            FormField("No. HP / WhatsApp", f.phone, type = KeyboardType.Phone, placeholder = "08…") { f = f.copy(phone = it) }

            SectionLabel("Status keanggotaan")
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                p?.keanggotaan.orEmpty().forEach { (k, label) ->
                    FilterChip(selected = f.status == k, onClick = { f = f.copy(status = k) }, label = { Text(label) })
                }
            }

            SectionLabel("Kepala keluarga (KK)")
            SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                SegmentedButton(selected = !gabung, onClick = { gabung = false }, shape = SegmentedButtonDefaults.itemShape(0, 2)) { Text("KK baru") }
                SegmentedButton(selected = gabung, onClick = { gabung = true }, shape = SegmentedButtonDefaults.itemShape(1, 2)) { Text("Gabung KK") }
            }
            if (!gabung) {
                Text("Jemaat ini menjadi kepala KK baru.", style = MaterialTheme.typography.bodySmall, color = Muted)
                FormField("Alamat rumah", f.address, singleLine = false) { f = f.copy(address = it) }
                if (p?.wilayah?.isNotEmpty() == true) {
                    Text("Wilayah", style = MaterialTheme.typography.labelLarge)
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        p.wilayah.forEach { (k, label) ->
                            FilterChip(selected = f.regionId == k, onClick = { f = f.copy(regionId = if (f.regionId == k) null else k) }, label = { Text(label) })
                        }
                    }
                }
            } else {
                val kk = f.family
                if (kk != null) {
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(horizontal = 14.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text("${kk.code} · ${kk.kepala ?: "tanpa kepala"}", fontWeight = FontWeight.SemiBold)
                                Text(listOfNotNull(kk.region, "${kk.anggota} anggota").joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
                            }
                            TextButton(onClick = { f = f.copy(family = null) }) { Text("Ganti") }
                        }
                    }
                    Text("Hubungan dengan kepala keluarga", style = MaterialTheme.typography.labelLarge)
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        p?.hubungan.orEmpty().forEach { (k, label) ->
                            FilterChip(selected = f.relation == k, onClick = { f = f.copy(relation = k) }, label = { Text(label) })
                        }
                    }
                } else {
                    OutlinedTextField(
                        value = kkCari, onValueChange = { kkCari = it }, modifier = Modifier.fillMaxWidth(),
                        placeholder = { Text("Cari kode KK, nama anggota, atau alamat") },
                        leadingIcon = { Icon(Icons.Filled.Search, null) }, singleLine = true, shape = RoundedCornerShape(14.dp),
                        keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Words),
                    )
                    kkHasil.forEach { k ->
                        OutlinedCard(onClick = { f = f.copy(family = k); kkCari = "" }, modifier = Modifier.fillMaxWidth()) {
                            Column(Modifier.padding(horizontal = 14.dp, vertical = 10.dp)) {
                                Text("${k.code} · ${k.kepala ?: "tanpa kepala"}", fontWeight = FontWeight.SemiBold)
                                Text(listOfNotNull(k.region, "${k.anggota} anggota").joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
                            }
                        }
                    }
                    if (kkCari.trim().length >= 2 && kkHasil.isEmpty()) Text("KK tidak ditemukan.", color = Muted)
                }
            }

            Button(
                onClick = {
                    scope.launch {
                        val id = vm.saveMember(if (gabung) f else f.copy(family = null))
                        if (id != null) { vm.addingMember = false; if (!gabung) vm.tawarLinkUntuk = id; vm.openMember(id) }
                    }
                },
                enabled = valid && !vm.busy,
                modifier = Modifier.fillMaxWidth().height(52.dp).padding(top = 4.dp), shape = RoundedCornerShape(14.dp),
            ) {
                if (vm.busy) CircularProgressIndicator(Modifier.size(22.dp), color = Color.White, strokeWidth = 2.dp)
                else Text("Simpan jemaat", style = MaterialTheme.typography.titleMedium)
            }
        }
    }

    if (pickDate) {
        val state = rememberDatePickerState(
            initialSelectedDateMillis = f.birthDate?.let { LocalDate.parse(it).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli() },
        )
        DatePickerDialog(
            onDismissRequest = { pickDate = false },
            confirmButton = {
                TextButton(onClick = {
                    state.selectedDateMillis?.let { f = f.copy(birthDate = Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().toString()) }
                    pickDate = false
                }) { Text("Pilih") }
            },
            dismissButton = { TextButton(onClick = { pickDate = false }) { Text("Batal") } },
        ) { DatePicker(state) }
    }
}
