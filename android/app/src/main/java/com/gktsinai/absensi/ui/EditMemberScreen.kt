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
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.data.MemberEdit
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

/** Ubah data pokok jemaat (+ alamat & wilayah KK bila boleh). */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
fun EditMemberScreen(vm: AppViewModel, id: Int, awal: MemberEdit, snackbar: @Composable () -> Unit) {
    val close = { vm.editing = null }
    BackHandler(onBack = close)
    val p = vm.profile
    val scope = rememberCoroutineScope()
    var e by remember(id) { mutableStateOf(awal) }
    var pickDate by remember { mutableStateOf(false) }

    Scaffold(
        snackbarHost = snackbar,
        topBar = { GktTopBar("Ubah Data Jemaat", awal.name, onBack = close) },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            FormField("Nama lengkap *", e.name, KeyboardCapitalization.Words) { e = e.copy(name = it) }
            FormField("Nama panggilan / alias", e.alias, KeyboardCapitalization.Words) { e = e.copy(alias = it) }

            SectionLabel("Jenis kelamin")
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                p?.kelamin.orEmpty().forEach { (k, label) ->
                    FilterChip(selected = e.gender == k, onClick = { e = e.copy(gender = if (e.gender == k) null else k) }, label = { Text(label) })
                }
            }

            SectionLabel("Tanggal lahir")
            Row(verticalAlignment = Alignment.CenterVertically) {
                OutlinedCard(onClick = { pickDate = true }, modifier = Modifier.weight(1f)) {
                    Text(e.birthDate?.let { tanggalPanjang(it) } ?: "Pilih tanggal (boleh kosong)", Modifier.padding(14.dp),
                        color = if (e.birthDate == null) Muted else Color.Unspecified)
                }
                if (e.birthDate != null) TextButton(onClick = { e = e.copy(birthDate = null) }) { Text("Hapus") }
            }

            FormField("No. HP / WhatsApp", e.phone, type = KeyboardType.Phone, placeholder = "08…") { e = e.copy(phone = it) }

            SectionLabel("Status keanggotaan")
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                p?.keanggotaan.orEmpty().forEach { (k, label) ->
                    FilterChip(selected = e.status == k, onClick = { e = e.copy(status = k) }, label = { Text(label) })
                }
            }

            SectionLabel("Keaktifan")
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(selected = e.aktif, onClick = { e = e.copy(aktif = true) }, label = { Text("Aktif") })
                FilterChip(selected = !e.aktif, onClick = { e = e.copy(aktif = false) }, label = { Text("Pasif") })
            }

            SectionLabel("Hubungan dalam keluarga")
            if (e.isHead) {
                Text("Kepala keluarga. Untuk mengganti, pakai \"Jadikan kepala\" pada anggota lain di profil.", style = MaterialTheme.typography.bodySmall, color = Muted)
            } else {
                FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    p?.hubungan.orEmpty().forEach { (k, label) ->
                        FilterChip(selected = e.relation == k, onClick = { e = e.copy(relation = k) }, label = { Text(label) })
                    }
                }
            }

            if (e.bisaUbahKk) {
                SectionLabel("Alamat KK (berlaku untuk satu keluarga)")
                FormField("Alamat rumah", e.kkAddress.orEmpty(), singleLine = false) { e = e.copy(kkAddress = it) }
                if (p?.wilayah?.isNotEmpty() == true) {
                    Text("Wilayah", style = MaterialTheme.typography.labelLarge)
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        p.wilayah.forEach { (k, label) ->
                            FilterChip(selected = e.kkRegionId == k, onClick = { e = e.copy(kkRegionId = if (e.kkRegionId == k) null else k) }, label = { Text(label) })
                        }
                    }
                }
            }

            Button(
                onClick = { scope.launch { if (vm.updateMember(id, e)) vm.editing = null } },
                enabled = e.name.isNotBlank() && !vm.busy,
                modifier = Modifier.fillMaxWidth().height(52.dp).padding(top = 4.dp), shape = RoundedCornerShape(14.dp),
            ) {
                if (vm.busy) CircularProgressIndicator(Modifier.size(22.dp), color = Color.White, strokeWidth = 2.dp)
                else Text("Simpan perubahan", style = MaterialTheme.typography.titleMedium)
            }
        }
    }

    if (pickDate) {
        val state = rememberDatePickerState(
            initialSelectedDateMillis = e.birthDate?.let { LocalDate.parse(it).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli() },
        )
        DatePickerDialog(
            onDismissRequest = { pickDate = false },
            confirmButton = {
                TextButton(onClick = {
                    state.selectedDateMillis?.let { e = e.copy(birthDate = Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().toString()) }
                    pickDate = false
                }) { Text("Pilih") }
            },
            dismissButton = { TextButton(onClick = { pickDate = false }) { Text("Batal") } },
        ) { DatePicker(state) }
    }
}
