package com.gktsinai.absensi.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel

/** Pengaturan tampilan untuk kenyamanan membaca: ukuran teks, kontras, tema. Tersimpan di HP ini. */
@Composable
fun SettingsScreen(vm: AppViewModel, onClose: () -> Unit) {
    BackHandler { onClose() }
    val store = vm.store
    Scaffold(topBar = { GktTopBar("Pengaturan Tampilan", "Tersimpan di HP ini", onBack = onClose) }) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            OutlinedCard(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp)) {
                    SectionLabel("Ukuran teks")
                    Spacer(Modifier.size(4.dp))
                    Tampilan.pilihanSkala.forEach { (s, label) ->
                        Pilihan(label, Tampilan.skala == s) { Tampilan.skala = s; store.skalaTeks = s }
                    }
                    Spacer(Modifier.size(8.dp))
                    // Contoh langsung, supaya terlihat ukurannya sebelum kembali.
                    Text("Contoh: Ibadah Umum · KU I", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                    Text("Minggu, 6 Desember 2026 · 120 jemaat hadir", style = MaterialTheme.typography.bodyMedium, color = Muted)
                }
            }

            OutlinedCard(Modifier.fillMaxWidth()) {
                Row(
                    Modifier.fillMaxWidth().clickable { Tampilan.kontras = !Tampilan.kontras; store.kontras = Tampilan.kontras }.padding(16.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column(Modifier.weight(1f)) {
                        Text("Teks lebih jelas", style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold)
                        Text("Tulisan abu-abu (keterangan) dibuat lebih pekat.", style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                    Switch(checked = Tampilan.kontras, onCheckedChange = { Tampilan.kontras = it; store.kontras = it })
                }
            }

            OutlinedCard(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp)) {
                    SectionLabel("Tema")
                    Spacer(Modifier.size(4.dp))
                    listOf(0 to "Ikuti setelan HP", 1 to "Terang", 2 to "Gelap").forEach { (t, label) ->
                        Pilihan(label, Tampilan.tema == t) { Tampilan.tema = t; store.tema = t }
                    }
                }
            }

            OutlinedButton(onClick = {
                Tampilan.skala = 1f; Tampilan.tema = 0; Tampilan.kontras = false
                store.skalaTeks = 1f; store.tema = 0; store.kontras = false
            }, modifier = Modifier.fillMaxWidth()) { Text("Kembalikan ke awal") }
        }
    }
}

@Composable
private fun Pilihan(label: String, selected: Boolean, onClick: () -> Unit) {
    Row(
        Modifier.fillMaxWidth().selectable(selected, role = Role.RadioButton, onClick = onClick).padding(vertical = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        RadioButton(selected = selected, onClick = null)
        Spacer(Modifier.size(10.dp))
        Text(label, style = MaterialTheme.typography.bodyLarge)
    }
}
