package com.gktsinai.absensi.ui

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ExitToApp
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.DateRange
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.material3.rememberDatePickerState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.R
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
fun HomeScreen(vm: AppViewModel, snackbar: @Composable () -> Unit, navInset: Boolean = true) {
    val profile = vm.profile
    val types = profile?.types.orEmpty()
    var typeId by rememberSaveable { mutableStateOf(vm.store.lastTypeId.takeIf { id -> types.any { it.id == id } } ?: types.firstOrNull()?.id) }
    var date by rememberSaveable { mutableStateOf(LocalDate.now().toString()) }
    var kebaktian by rememberSaveable { mutableStateOf(vm.store.lastKebaktian ?: profile?.kebaktian?.firstOrNull()) }
    var pickDate by rememberSaveable { mutableStateOf(false) }
    var askLogout by rememberSaveable { mutableStateOf(false) }
    val type = types.firstOrNull { it.id == typeId }
    var showAbout by rememberSaveable { mutableStateOf(false) }
    var showSettings by rememberSaveable { mutableStateOf(false) }
    if (showSettings) {
        SettingsScreen(vm) { showSettings = false }
        return
    }
    if (showAbout) {
        AboutScreen(vm) { showAbout = false }
        return
    }
    UpdatePrompt(vm) { showAbout = true }
    // Ada versi baru di server: ikon Info jadi merah (diperiksa setiap layar ini dibuka, hanya versi release).
    val ctx = androidx.compose.ui.platform.LocalContext.current
    var adaUpdate by androidx.compose.runtime.remember { mutableStateOf(false) }
    androidx.compose.runtime.LaunchedEffect(Unit) {
        if (!com.gktsinai.absensi.BuildConfig.DEBUG) {
            adaUpdate = runCatching { com.gktsinai.absensi.data.Updater(ctx.applicationContext, vm.store).check().available }.getOrDefault(false)
        }
    }

    Scaffold(
        snackbarHost = snackbar,
        topBar = {
            TopAppBar(
                title = {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(Modifier.size(36.dp).clip(CircleShape).background(Color.White), contentAlignment = Alignment.Center) {
                            Image(painterResource(R.drawable.logo_gkt), null, Modifier.size(26.dp))
                        }
                        Spacer(Modifier.width(10.dp))
                        Column {
                            Text("Absensi Ibadah", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                            Text(profile?.church.orEmpty(), style = MaterialTheme.typography.bodySmall, color = Color.White.copy(alpha = .85f))
                            // Penanda server: online (hosting) atau lokal (laptop), supaya tidak tertukar.
                            val online = vm.store.server.contains("cattleyaapp.com")
                            Text(
                                if (online) "Server online" else "Server LOKAL: " + vm.store.server.substringAfter("://"),
                                style = MaterialTheme.typography.labelSmall,
                                color = if (online) Color.White.copy(alpha = .7f) else Color(0xFFFFD54F),
                                fontWeight = if (online) FontWeight.Normal else FontWeight.Bold,
                            )
                        }
                    }
                },
                actions = {
                    IconButton(onClick = { vm.refreshProfile() }) { Icon(Icons.Filled.Refresh, "Perbarui") }
                    IconButton(onClick = { showSettings = true }) { Icon(Icons.Filled.Settings, "Pengaturan tampilan") }
                    IconButton(onClick = { showAbout = true }) {
                        Box {
                            Icon(Icons.Filled.Info, if (adaUpdate) "Ada versi baru" else "Tentang & update aplikasi",
                                tint = if (adaUpdate) Color(0xFFFF5252) else Color.White)
                            if (adaUpdate) Box(Modifier.align(Alignment.TopEnd).size(9.dp).clip(CircleShape).background(Color(0xFFFF1744)))
                        }
                    }
                    IconButton(onClick = { askLogout = true }) { Icon(Icons.AutoMirrored.Filled.ExitToApp, "Keluar") }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = GktGreen, titleContentColor = Color.White, actionIconContentColor = Color.White,
                ),
            )
        },
        bottomBar = {
            Box(Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.surface).then(if (navInset) Modifier.navigationBarsPadding() else Modifier).padding(16.dp)) {
                Button(
                    onClick = { type?.let { vm.openSession(it, date, kebaktian) } },
                    enabled = type != null && !vm.busy,
                    modifier = Modifier.fillMaxWidth().height(56.dp),
                    shape = RoundedCornerShape(14.dp),
                ) {
                    if (vm.busy) CircularProgressIndicator(Modifier.size(22.dp), color = Color.White, strokeWidth = 2.dp)
                    else Text("Mulai Absen", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                }
            }
        },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(14.dp),
        ) {
            Text("Shalom, ${profile?.userName.orEmpty()}", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            if (profile?.aksesJemaat == true) UltahCard(vm)

            Label("Tanggal")
            OutlinedCard(onClick = { pickDate = true }, modifier = Modifier.fillMaxWidth()) {
                Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                    Icon(Icons.Filled.DateRange, null, tint = MaterialTheme.colorScheme.primary)
                    Spacer(Modifier.width(12.dp))
                    Text(tanggalPanjang(date), style = MaterialTheme.typography.titleMedium, modifier = Modifier.weight(1f))
                    Text("Ubah", color = MaterialTheme.colorScheme.primary, fontWeight = FontWeight.SemiBold)
                }
            }

            Label("Ibadah")
            if (types.isEmpty()) {
                Text("Belum ada jenis ibadah yang bisa Anda absen.", color = Muted)
            }
            types.forEach { t ->
                val sel = t.id == typeId
                OutlinedCard(
                    onClick = { typeId = t.id },
                    modifier = Modifier.fillMaxWidth(),
                    border = BorderStroke(if (sel) 2.dp else 1.dp, if (sel) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.outlineVariant),
                ) {
                    Column(Modifier.padding(horizontal = 16.dp, vertical = 14.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(t.name, style = MaterialTheme.typography.titleMedium, fontWeight = if (sel) FontWeight.Bold else FontWeight.Normal)
                                if (t.countOnly) Text("Hanya jumlah hadir", style = MaterialTheme.typography.bodySmall, color = Muted)
                            }
                            if (sel) Icon(Icons.Filled.CheckCircle, null, tint = MaterialTheme.colorScheme.primary)
                        }
                        // Ibadah Umum: pilih kebaktian (KU I / KU II / Gabungan) langsung di bawah namanya.
                        if (sel && t.umum && profile?.kebaktian?.isNotEmpty() == true) {
                            Spacer(Modifier.height(10.dp))
                            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                profile.kebaktian.forEach { k ->
                                    FilterChip(selected = kebaktian == k, onClick = { kebaktian = k }, label = { Text(k, Modifier.padding(vertical = 8.dp)) })
                                }
                            }
                        }
                    }
                }
            }
            Spacer(Modifier.height(8.dp))
        }
    }

    if (pickDate) {
        val state = rememberDatePickerState(
            initialSelectedDateMillis = LocalDate.parse(date).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli(),
        )
        DatePickerDialog(
            onDismissRequest = { pickDate = false },
            confirmButton = {
                TextButton(onClick = {
                    state.selectedDateMillis?.let { date = Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().toString() }
                    pickDate = false
                }) { Text("Pilih") }
            },
            dismissButton = { TextButton(onClick = { pickDate = false }) { Text("Batal") } },
        ) { DatePicker(state) }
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
private fun Label(text: String) {
    Text(text.uppercase(), style = MaterialTheme.typography.labelMedium, color = Muted, fontWeight = FontWeight.SemiBold)
}

/** Jemaat yang berulang tahun hari ini s.d. 6 hari ke depan. */
@Composable
private fun UltahCard(vm: AppViewModel) {
    var list by androidx.compose.runtime.remember { mutableStateOf<List<com.gktsinai.absensi.data.UltahRow>>(emptyList()) }
    var semua by rememberSaveable { mutableStateOf(false) }
    androidx.compose.runtime.LaunchedEffect(vm.memberVersion) { list = vm.ulangTahun() }
    if (list.isEmpty()) return
    OutlinedCard(
        modifier = Modifier.fillMaxWidth(),
        colors = androidx.compose.material3.CardDefaults.outlinedCardColors(containerColor = MaterialTheme.colorScheme.secondaryContainer),
        border = BorderStroke(1.dp, GktGold.copy(alpha = .5f)),
    ) {
        Column(Modifier.padding(horizontal = 16.dp, vertical = 12.dp)) {
            Text("🎂  Ulang tahun minggu ini (${list.size})", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold,
                color = MaterialTheme.colorScheme.onSecondaryContainer)
            val tampil = if (semua) list else list.take(3)
            tampil.forEach { u ->
                Row(
                    Modifier.fillMaxWidth().clickable { vm.openMember(u.id) }.padding(vertical = 6.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column(Modifier.weight(1f)) {
                        Text(u.name, style = MaterialTheme.typography.bodyLarge, fontWeight = if (u.hariIni) FontWeight.Bold else FontWeight.Normal)
                        Text(listOfNotNull("${u.umur} th", u.region).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                    Text(
                        if (u.hariIni) "Hari ini" else tanggalPendek(u.date).substringBeforeLast(" "),
                        style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.SemiBold,
                        color = if (u.hariIni) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSecondaryContainer,
                    )
                }
            }
            if (list.size > 3) {
                TextButton(onClick = { semua = !semua }, modifier = Modifier.align(Alignment.End)) {
                    Text(if (semua) "Sembunyikan" else "Lihat semua (${list.size})")
                }
            }
        }
    }
}
