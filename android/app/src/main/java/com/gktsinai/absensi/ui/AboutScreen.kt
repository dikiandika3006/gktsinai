package com.gktsinai.absensi.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.BuildConfig
import com.gktsinai.absensi.R
import com.gktsinai.absensi.data.ApiException
import com.gktsinai.absensi.data.UpdateInfo
import com.gktsinai.absensi.data.Updater
import kotlinx.coroutines.launch
import java.io.File

/** Status alur pembaruan APK. */
private sealed interface Upd {
    data object Idle : Upd
    data object Checking : Upd
    data object Latest : Upd
    data class Available(val info: UpdateInfo) : Upd
    data class Downloading(val info: UpdateInfo, val progress: Float) : Upd
    data class Ready(val info: UpdateInfo, val file: File) : Upd
    data class Failed(val message: String) : Upd
}

private fun ukuran(bytes: Long): String = if (bytes >= 1_048_576) "%.1f MB".format(bytes / 1_048_576.0) else "${bytes / 1024} KB"

/** Halaman About: versi aplikasi + tombol Update APK. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AboutScreen(vm: AppViewModel, onClose: () -> Unit) {
    val context = LocalContext.current
    val updater = remember { Updater(context.applicationContext, vm.store) }
    val scope = rememberCoroutineScope()
    var state by remember { mutableStateOf<Upd>(Upd.Idle) }
    // Pembaruan wajib (versi release): halaman ini tidak bisa ditinggalkan sebelum update.
    val wajib = !BuildConfig.DEBUG && when (val s = state) {
        is Upd.Available -> s.info.mandatory
        is Upd.Downloading -> s.info.mandatory
        is Upd.Ready -> s.info.mandatory
        else -> false
    }
    BackHandler { if (!wajib) onClose() }

    fun check() = scope.launch {
        state = Upd.Checking
        state = try {
            val info = updater.check()
            updater.markChecked()
            if (info.available) Upd.Available(info) else Upd.Latest
        } catch (e: ApiException) {
            Upd.Failed(e.message ?: "Gagal memeriksa pembaruan.")
        }
    }

    fun download(info: UpdateInfo) = scope.launch {
        state = Upd.Downloading(info, 0f)
        state = try {
            val file = updater.download(info) { p -> state = Upd.Downloading(info, p) }
            Upd.Ready(info, file)
        } catch (e: ApiException) {
            Upd.Failed(e.message ?: "Gagal mengunduh.")
        }
    }

    LaunchedEffect(Unit) { check() }

    Scaffold(
        topBar = {
            TopAppBar(
                navigationIcon = { if (!wajib) IconButton(onClick = onClose) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Kembali") } },
                title = { Text("Tentang Aplikasi", fontWeight = FontWeight.Bold) },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = GktGreen, titleContentColor = Color.White, navigationIconContentColor = Color.White,
                ),
            )
        },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).verticalScroll(rememberScrollState()).padding(20.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            Box(Modifier.size(96.dp).clip(CircleShape).background(Color.White), contentAlignment = Alignment.Center) {
                Image(painterResource(R.drawable.logo_gkt), null, Modifier.size(72.dp))
            }
            Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Text("Absensi Ibadah", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold, color = MaterialTheme.colorScheme.onPrimaryContainer)
                Text(vm.profile?.church.orEmpty(), color = Muted)
                Spacer(Modifier.height(6.dp))
                Text(
                    "Versi ${BuildConfig.VERSION_NAME} (kode ${BuildConfig.VERSION_CODE})" + if (BuildConfig.DEBUG) " · debug" else "",
                    style = MaterialTheme.typography.labelLarge,
                )
                Text("Server: " + vm.store.server.substringAfter("://"), style = MaterialTheme.typography.bodySmall, color = Muted)
            }

            Card(
                Modifier.fillMaxWidth(),
                shape = RoundedCornerShape(16.dp),
                colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surfaceContainer),
            ) {
                Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("Pembaruan aplikasi", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                    UpdateBody(state, updater, onCheck = { check() }, onDownload = { download(it) })
                }
            }
        }
    }
}

@Composable
private fun UpdateBody(state: Upd, updater: Updater, onCheck: () -> Unit, onDownload: (UpdateInfo) -> Unit) {
    when (state) {
        Upd.Idle, Upd.Checking -> {
            Text("Memeriksa versi terbaru…", color = Muted)
            LinearProgressIndicator(Modifier.fillMaxWidth())
        }
        Upd.Latest -> {
            Text("Aplikasi sudah versi terbaru ✓", color = MaterialTheme.colorScheme.onPrimaryContainer, fontWeight = FontWeight.SemiBold)
            OutlinedButton(onClick = onCheck, modifier = Modifier.fillMaxWidth()) { Text("Periksa lagi") }
        }
        is Upd.Failed -> {
            Text(state.message, color = MaterialTheme.colorScheme.error)
            OutlinedButton(onClick = onCheck, modifier = Modifier.fillMaxWidth()) { Text("Coba lagi") }
        }
        is Upd.Available -> {
            InfoVersi(state.info)
            if (BuildConfig.DEBUG) {
                Text(
                    "Ini aplikasi versi debug. Update APK hanya untuk aplikasi versi release (terpasang terpisah).",
                    style = MaterialTheme.typography.bodySmall, color = Muted,
                )
            }
            Button(onClick = { onDownload(state.info) }, modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(14.dp)) {
                Text("Update APK (${ukuran(state.info.size)})", style = MaterialTheme.typography.titleMedium)
            }
        }
        is Upd.Downloading -> {
            InfoVersi(state.info)
            Text("Mengunduh… ${(state.progress * 100).toInt()}%", color = Muted)
            LinearProgressIndicator(progress = { state.progress }, modifier = Modifier.fillMaxWidth())
        }
        is Upd.Ready -> {
            InfoVersi(state.info)
            Text("Unduhan selesai. Tekan Pasang, lalu Instal di layar berikutnya.", color = MaterialTheme.colorScheme.onPrimaryContainer)
            InstallButton(state.file, updater)
        }
    }
}

@Composable
private fun InfoVersi(info: UpdateInfo) {
    Text(
        "Versi baru ${info.versionName}" + (info.date?.let { " · ${tanggalPanjang(it)}" + (info.time?.let { t -> ", $t WIB" } ?: "") } ?: ""),
        fontWeight = FontWeight.SemiBold, color = MaterialTheme.colorScheme.onPrimaryContainer,
    )
    if (info.mandatory) Text("Pembaruan wajib", color = MaterialTheme.colorScheme.error, fontWeight = FontWeight.SemiBold)
    info.notes?.let { Text(it, style = MaterialTheme.typography.bodyMedium) }
}

@Composable
private fun InstallButton(file: File, updater: Updater) {
    var askPermission by remember { mutableStateOf(false) }
    Button(
        onClick = { if (updater.canInstall()) updater.install(file) else askPermission = true },
        modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(14.dp),
    ) { Text("Pasang", style = MaterialTheme.typography.titleMedium) }
    if (askPermission) {
        AlertDialog(
            onDismissRequest = { askPermission = false },
            title = { Text("Izinkan pemasangan") },
            text = { Text("Sekali ini saja: aktifkan \"Izinkan dari sumber ini\" untuk aplikasi Absensi, lalu kembali dan tekan Pasang lagi.") },
            confirmButton = { TextButton(onClick = { askPermission = false; updater.openInstallPermission() }) { Text("Buka pengaturan") } },
            dismissButton = { TextButton(onClick = { askPermission = false }) { Text("Batal") } },
        )
    }
}

/**
 * Cek otomatis saat beranda dibuka (paling sering 12 jam sekali, hanya versi release).
 * Versi wajib: dialog tidak bisa ditutup selain lewat Update.
 */
@Composable
fun UpdatePrompt(vm: AppViewModel, onOpenAbout: () -> Unit) {
    if (BuildConfig.DEBUG) return
    val context = LocalContext.current
    val updater = remember { Updater(context.applicationContext, vm.store) }
    var info by remember { mutableStateOf<UpdateInfo?>(null) }
    LaunchedEffect(Unit) {
        if (!updater.dueForAutoCheck()) return@LaunchedEffect
        runCatching { updater.check() }.getOrNull()?.let {
            updater.markChecked()
            if (it.available) info = it
        }
    }
    val i = info ?: return
    AlertDialog(
        onDismissRequest = { if (!i.mandatory) info = null },
        title = { Text(if (i.mandatory) "Pembaruan wajib" else "Versi baru tersedia") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Text("Versi ${i.versionName} (${ukuran(i.size)})", fontWeight = FontWeight.SemiBold)
                i.notes?.let { Text(it) }
                if (i.mandatory) Text("Aplikasi perlu diperbarui agar tetap bisa dipakai.", textAlign = TextAlign.Start, color = Muted)
            }
        },
        confirmButton = { TextButton(onClick = { info = null; onOpenAbout() }) { Text("Update") } },
        dismissButton = { if (!i.mandatory) TextButton(onClick = { info = null }) { Text("Nanti") } },
    )
}
