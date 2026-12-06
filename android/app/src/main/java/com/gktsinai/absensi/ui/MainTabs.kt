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
                            icon = { Icon(icon, null) },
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
            }
        }
    }
}
