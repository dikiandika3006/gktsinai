package com.gktsinai.absensi

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.viewModels
import androidx.compose.foundation.layout.imePadding
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.ui.Modifier
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import com.gktsinai.absensi.ui.AbsenScreen
import com.gktsinai.absensi.ui.AbsensiTheme
import com.gktsinai.absensi.ui.MainTabs
import com.gktsinai.absensi.ui.LoginScreen

class MainActivity : ComponentActivity() {
    private val vm: AppViewModel by viewModels()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        com.gktsinai.absensi.ui.Tampilan.apply {
            skala = vm.store.skalaTeks; tema = vm.store.tema; kontras = vm.store.kontras
        }
        setContent {
            AbsensiTheme { App(vm) }
        }
    }
}

@Composable
fun App(vm: AppViewModel) {
    val snackbar = remember { SnackbarHostState() }
    LaunchedEffect(Unit) {
        vm.messages.collect { snackbar.currentSnackbarData?.dismiss(); snackbar.showSnackbar(it) }
    }
    // imePadding: pesan tetap terlihat di atas keyboard.
    val host = @Composable { SnackbarHost(snackbar, Modifier.imePadding()) }
    when (vm.screen) {
        Screen.Login -> LoginScreen(vm, host)
        Screen.Home -> MainTabs(vm, host)
        Screen.Absen -> vm.absen?.let { AbsenScreen(vm, it, host) } ?: MainTabs(vm, host)
    }
}
