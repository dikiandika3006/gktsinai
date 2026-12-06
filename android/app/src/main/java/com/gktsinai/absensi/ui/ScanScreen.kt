package com.gktsinai.absensi.ui

import android.Manifest
import android.content.pm.PackageManager
import android.media.AudioManager
import android.media.ToneGenerator
import android.view.HapticFeedbackConstants
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.camera.core.ImageAnalysis
import androidx.camera.mlkit.vision.MlKitAnalyzer
import androidx.camera.view.LifecycleCameraController
import androidx.camera.view.PreviewView
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material3.Button
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.compose.LocalLifecycleOwner
import com.gktsinai.absensi.AbsenState
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.ScanResult
import com.google.mlkit.vision.barcode.BarcodeScannerOptions
import com.google.mlkit.vision.barcode.BarcodeScanning
import com.google.mlkit.vision.barcode.common.Barcode

/** Pindai kartu QR jemaat terus-menerus: tiap kartu terbaca langsung dicentang hadir, dengan bunyi & getar. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ScanScreen(vm: AppViewModel, st: AbsenState, onClose: () -> Unit) {
    BackHandler(onBack = onClose)
    val ctx = LocalContext.current
    var granted by remember {
        mutableStateOf(ContextCompat.checkSelfPermission(ctx, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED)
    }
    val ask = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted = it }
    var torch by remember { mutableStateOf(false) }
    var last by remember { mutableStateOf<ScanResult?>(null) }
    var count by remember { mutableStateOf(0) }

    Scaffold(
        containerColor = Color.Black,
        topBar = {
            TopAppBar(
                navigationIcon = { IconButton(onClick = onClose) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Kembali") } },
                title = { Text("Scan kartu jemaat", fontWeight = FontWeight.Bold) },
                actions = {
                    if (granted) TextButton(onClick = { torch = !torch }) {
                        Text(if (torch) "Lampu: nyala" else "Lampu", color = Color.White, fontWeight = FontWeight.SemiBold)
                    }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = GktGreen, titleContentColor = Color.White,
                    navigationIconContentColor = Color.White, actionIconContentColor = Color.White,
                ),
            )
        },
    ) { pad ->
        Box(Modifier.fillMaxSize().padding(pad)) {
            if (granted) {
                Camera(torch) { code ->
                    val r = vm.scan(code)
                    if (r is ScanResult.Ok) count++
                    last = r
                    r
                }
                // Bingkai bidik
                Box(
                    Modifier.align(Alignment.Center).padding(bottom = 120.dp).size(240.dp)
                        .border(3.dp, Color.White.copy(alpha = .85f), RoundedCornerShape(20.dp)),
                )
            } else {
                Column(
                    Modifier.fillMaxSize().padding(32.dp),
                    verticalArrangement = Arrangement.Center, horizontalAlignment = Alignment.CenterHorizontally,
                ) {
                    Text("Izinkan kamera untuk memindai kartu QR jemaat.", color = Color.White, textAlign = TextAlign.Center)
                    Spacer(Modifier.height(16.dp))
                    Button(onClick = { ask.launch(Manifest.permission.CAMERA) }) { Text("Izinkan kamera") }
                }
            }
            ResultPanel(st, last, count, Modifier.align(Alignment.BottomCenter))
        }
    }
}

@Composable
private fun ResultPanel(st: AbsenState, last: ScanResult?, count: Int, modifier: Modifier) {
    val (bg, judul, isi) = when (last) {
        null -> Triple(Color(0xFF1F2A24), "Arahkan kamera ke QR di kartu jemaat", "Kartu terbaca langsung dicatat hadir.")
        is ScanResult.Ok -> Triple(GktGreen, last.name, "Hadir ✓")
        is ScanResult.Already -> Triple(Color(0xFF8A6D00), last.name, "Sudah hadir" + (last.at?.let { " sejak ${jam(it)}" } ?: ""))
        is ScanResult.Other -> Triple(Color(0xFF8A6D00), last.name, "Sudah hadir di ${last.kebaktian}")
        is ScanResult.Unknown -> Triple(Color(0xFFB42318), "Kode tidak dikenal", "\"${last.code.take(40)}\" tidak ada di daftar ibadah ini.")
    }
    Surface(color = bg, shape = RoundedCornerShape(topStart = 20.dp, topEnd = 20.dp), modifier = modifier.fillMaxWidth()) {
        Column(Modifier.padding(horizontal = 20.dp, vertical = 16.dp)) {
            Text(judul, color = Color.White, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, maxLines = 2)
            Text(isi, color = Color.White.copy(alpha = .9f), style = MaterialTheme.typography.bodyMedium)
            Spacer(Modifier.height(10.dp))
            Row(
                Modifier.fillMaxWidth().background(Color.Black.copy(alpha = .18f), RoundedCornerShape(10.dp)).padding(horizontal = 12.dp, vertical = 8.dp),
                horizontalArrangement = Arrangement.SpaceBetween,
            ) {
                Text("$count dipindai", color = Color.White, style = MaterialTheme.typography.labelLarge)
                Text("${st.present.size + st.guests.size} hadir · ${if (st.pending > 0) "${st.pending} menunggu kirim" else "tersinkron"}",
                    color = Color.White, style = MaterialTheme.typography.labelLarge)
            }
        }
    }
}

/** Pratinjau kamera + ML Kit. Kode yang sama diabaikan 3 detik agar tidak dobel. */
@Composable
private fun Camera(torch: Boolean, onCode: (String) -> ScanResult) {
    val ctx = LocalContext.current
    val owner = LocalLifecycleOwner.current
    val view = LocalView.current
    val controller = remember { LifecycleCameraController(ctx) }
    val tone = remember { runCatching { ToneGenerator(AudioManager.STREAM_MUSIC, 90) }.getOrNull() }
    var lastCode by remember { mutableStateOf("") }
    var lastAt by remember { mutableStateOf(0L) }

    DisposableEffect(owner) {
        val scanner = BarcodeScanning.getClient(
            BarcodeScannerOptions.Builder().setBarcodeFormats(Barcode.FORMAT_QR_CODE, Barcode.FORMAT_CODE_128).build(),
        )
        val main = ContextCompat.getMainExecutor(ctx)
        controller.setImageAnalysisAnalyzer(
            main,
            MlKitAnalyzer(listOf(scanner), ImageAnalysis.COORDINATE_SYSTEM_VIEW_REFERENCED, main) { result ->
                val code = result.getValue(scanner)?.firstOrNull()?.rawValue?.trim()
                if (code.isNullOrEmpty()) return@MlKitAnalyzer
                val now = System.currentTimeMillis()
                if ((code == lastCode && now - lastAt < 3000) || now - lastAt < 700) return@MlKitAnalyzer
                lastCode = code
                lastAt = now
                when (onCode(code)) {
                    is ScanResult.Ok -> {
                        tone?.startTone(ToneGenerator.TONE_PROP_BEEP, 150)
                        view.performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY)
                    }
                    is ScanResult.Unknown -> {
                        tone?.startTone(ToneGenerator.TONE_PROP_NACK, 300)
                        view.performHapticFeedback(HapticFeedbackConstants.LONG_PRESS)
                    }
                    else -> {
                        tone?.startTone(ToneGenerator.TONE_PROP_ACK, 200)
                        view.performHapticFeedback(HapticFeedbackConstants.LONG_PRESS)
                    }
                }
            },
        )
        controller.bindToLifecycle(owner)
        onDispose {
            controller.unbind()
            scanner.close()
            tone?.release()
        }
    }
    DisposableEffect(torch) {
        controller.enableTorch(torch)
        onDispose { }
    }
    AndroidView(
        factory = { PreviewView(it).apply { this.controller = controller; scaleType = PreviewView.ScaleType.FILL_CENTER } },
        modifier = Modifier.fillMaxSize(),
    )
}
