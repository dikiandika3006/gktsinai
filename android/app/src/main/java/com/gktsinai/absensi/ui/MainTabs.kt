package com.gktsinai.absensi.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.CheckCircle
import androidx.compose.material.icons.filled.DateRange
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.Settings
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.platform.LocalContext
import androidx.compose.material3.Icon
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.Tab

/** Beranda dengan menu bawah: Absen, Laporan, Jemaat (sesuai hak akses). */
@Composable
fun MainTabs(vm: AppViewModel, snackbar: @Composable () -> Unit) {
    val p = vm.profile
    // Layar di atas menu: detail jemaat / tambah jemaat.
    if (vm.addingMember) {
        AddMemberScreen(vm, snackbar)
        return
    }
    vm.editing?.let { (id, awal) ->
        EditMemberScreen(vm, id, awal, snackbar)
        return
    }
    vm.memberStack.lastOrNull()?.let { id ->
        MemberDetailScreen(vm, id, snackbar)
        return
    }

    val tabs = buildList {
        add(Triple(Tab.Absen, "Absen", Icons.Filled.CheckCircle))
        if (p?.aksesLaporan == true) add(Triple(Tab.Laporan, "Laporan", Icons.Filled.DateRange))
        if (p?.aksesJemaat == true) add(Triple(Tab.Jemaat, "Jemaat", Icons.Filled.Person))
        add(Triple(Tab.Pengaturan, "Pengaturan", Icons.Filled.Settings))
    }
    // Cek versi baru di server (hanya versi release), untuk tanda merah di tab Pengaturan.
    val ctx = LocalContext.current
    var adaUpdate by remember { mutableStateOf(false) }
    LaunchedEffect(Unit) {
        if (!com.gktsinai.absensi.BuildConfig.DEBUG) {
            adaUpdate = runCatching { com.gktsinai.absensi.data.Updater(ctx.applicationContext, vm.store).check().available }.getOrDefault(false)
        }
    }
    val tab = vm.tab.takeIf { t -> tabs.any { it.first == t } } ?: Tab.Absen
    BackHandler(enabled = tab != Tab.Absen) { vm.tab = Tab.Absen }

    Scaffold(
        contentWindowInsets = WindowInsets(0),
        bottomBar = {
            if (tabs.size > 1) {
                NavigationBar {
                    tabs.forEach { (t, label, icon: ImageVector) ->
                        NavigationBarItem(
                            selected = tab == t,
                            onClick = { vm.tab = t },
                            icon = {
                                // Titik merah di tab Pengaturan bila ada versi baru aplikasi.
                                if (t == Tab.Pengaturan && adaUpdate) BadgedBox(badge = { Badge() }) { Icon(icon, "Ada versi baru") } else Icon(icon, null)
                            },
                            label = { Text(label) },
                            colors = NavigationBarItemDefaults.colors(indicatorColor = androidx.compose.material3.MaterialTheme.colorScheme.primaryContainer),
                        )
                    }
                }
            }
        },
    ) { pad ->
        Box(Modifier.fillMaxSize().padding(pad)) {
            val inset = tabs.size <= 1 // tanpa menu bawah: layar sendiri yang menjaga jarak dari tombol navigasi HP
            when (tab) {
                Tab.Absen -> HomeScreen(vm, snackbar, navInset = inset)
                Tab.Laporan -> LaporanScreen(vm, snackbar)
                Tab.Jemaat -> JemaatScreen(vm, snackbar)
                Tab.Pengaturan -> SettingsScreen(vm, adaUpdate, snackbar)
            }
        }
    }
}
