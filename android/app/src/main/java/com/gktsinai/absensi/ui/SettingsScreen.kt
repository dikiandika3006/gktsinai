package com.gktsinai.absensi.ui

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ExitToApp
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.RadioButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.BuildConfig

/** Tab Pengaturan: akun, update aplikasi, dan tampilan (ukuran teks, kontras, tema; tersimpan di HP ini). */
@Composable
fun SettingsScreen(vm: AppViewModel, adaUpdate: Boolean, snackbar: @Composable () -> Unit) {
    val store = vm.store
    var showAbout by rememberSaveable { mutableStateOf(false) }
    var askLogout by rememberSaveable { mutableStateOf(false) }
    if (showAbout) {
        AboutScreen(vm) { showAbout = false }
        return
    }
    Scaffold(
        snackbarHost = snackbar,
        contentWindowInsets = WindowInsets(0),
        topBar = { GktTopBar("Pengaturan", vm.profile?.church) },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            // Akun
            OutlinedCard(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp)) {
                    SectionLabel("Akun")
                    Spacer(Modifier.size(4.dp))
                    Text(vm.profile?.userName.orEmpty(), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                    Text("Username: " + store.lastUsername, style = MaterialTheme.typography.bodyMedium, color = Muted)
                    Spacer(Modifier.size(10.dp))
                    OutlinedButton(onClick = { askLogout = true }, modifier = Modifier.fillMaxWidth()) {
                        Icon(Icons.AutoMirrored.Filled.ExitToApp, null, Modifier.size(18.dp)); Spacer(Modifier.size(8.dp)); Text("Keluar")
                    }
                }
            }

            // Aplikasi & update
            OutlinedCard(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp)) {
                    SectionLabel("Aplikasi")
                    Spacer(Modifier.size(4.dp))
                    Text("Versi ${BuildConfig.VERSION_NAME}" + if (BuildConfig.DEBUG) " · debug" else "", style = MaterialTheme.typography.bodyLarge)
                    if (adaUpdate) {
                        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(top = 4.dp)) {
                            Box(Modifier.size(10.dp).clip(CircleShape).background(Color(0xFFE53935)))
                            Spacer(Modifier.size(8.dp))
                            Text("Ada versi baru!", color = Color(0xFFE53935), fontWeight = FontWeight.Bold)
                        }
                    }
                    Spacer(Modifier.size(10.dp))
                    Button(
                        onClick = { showAbout = true }, modifier = Modifier.fillMaxWidth(),
                        colors = if (adaUpdate) ButtonDefaults.buttonColors(containerColor = Color(0xFFE53935), contentColor = Color.White) else ButtonDefaults.buttonColors(),
                    ) {
                        Icon(Icons.Filled.Refresh, null, Modifier.size(18.dp)); Spacer(Modifier.size(8.dp))
                        Text(if (adaUpdate) "Update aplikasi sekarang" else "Periksa update")
                    }
                }
            }

            // Tampilan
            OutlinedCard(Modifier.fillMaxWidth()) {
                Column(Modifier.padding(16.dp)) {
                    SectionLabel("Ukuran teks")
                    Spacer(Modifier.size(4.dp))
                    Tampilan.pilihanSkala.forEach { (s, label) ->
                        Pilihan(label, Tampilan.skala == s) { Tampilan.skala = s; store.skalaTeks = s }
                    }
                    Spacer(Modifier.size(8.dp))
                    // Contoh langsung, supaya terlihat ukurannya.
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

            TextButton(onClick = {
                Tampilan.skala = 1f; Tampilan.tema = 0; Tampilan.kontras = false
                store.skalaTeks = 1f; store.tema = 0; store.kontras = false
            }, modifier = Modifier.align(Alignment.CenterHorizontally)) { Text("Kembalikan tampilan ke awal") }
        }
    }

    if (askLogout) {
        AlertDialog(
            onDismissRequest = { askLogout = false },
            title = { Text("Keluar?") },
            text = { Text("Anda perlu login lagi untuk mengabsen.") },
            confirmButton = { TextButton(onClick = { askLogout = false; vm.logout() }) { Text("Keluar") } },
            dismissButton = { TextButton(onClick = { askLogout = false }) { Text("Batal") } },
        )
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
