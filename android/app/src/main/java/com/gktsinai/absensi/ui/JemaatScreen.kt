package com.gktsinai.absensi.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Search
import androidx.compose.material.icons.filled.Star
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SegmentedButton
import androidx.compose.material3.SegmentedButtonDefaults
import androidx.compose.material3.SingleChoiceSegmentedButtonRow
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.data.FamilyGroup
import com.gktsinai.absensi.data.MemberRow
import com.gktsinai.absensi.data.PerhatianRow
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/** Daftar jemaat (sesuai cakupan peran) + tombol tambah jemaat. */
@Composable
fun JemaatScreen(vm: AppViewModel, snackbar: @Composable () -> Unit) {
    val scope = rememberCoroutineScope()
    var cari by rememberSaveable { mutableStateOf("") }
    var rows by remember { mutableStateOf<List<MemberRow>>(emptyList()) }
    var page by remember { mutableIntStateOf(1) }
    var next by remember { mutableStateOf(false) }
    var loading by remember { mutableStateOf(true) }
    var mode by rememberSaveable { mutableIntStateOf(0) } // 0 = semua, 1 = perlu perhatian
    var perKeluarga by rememberSaveable { mutableStateOf(true) } // default: dikelompokkan per KK
    var kel by remember { mutableStateOf<List<FamilyGroup>>(emptyList()) }

    suspend fun muat(hal: Int) {
        loading = true
        if (perKeluarga) {
            vm.keluarga(cari.trim(), hal)?.let { (r, n) -> kel = if (hal == 1) r else kel + r; next = n; page = hal }
        } else {
            vm.members(cari.trim(), hal)?.let { (r, n) -> rows = if (hal == 1) r else rows + r; next = n; page = hal }
        }
        loading = false
    }

    LaunchedEffect(cari, vm.memberVersion, perKeluarga) {
        if (cari.isNotEmpty()) delay(350)
        muat(1)
    }

    Scaffold(
        snackbarHost = snackbar,
        contentWindowInsets = WindowInsets(0),
        topBar = { GktTopBar("Data Jemaat", vm.profile?.church) },
        floatingActionButton = {
            if (vm.profile?.tambahJemaat == true) {
                ExtendedFloatingActionButton(
                    onClick = { vm.addingMember = true },
                    icon = { Icon(Icons.Filled.Add, null) }, text = { Text("Jemaat") },
                    containerColor = GktGreen, contentColor = Color.White,
                )
            }
        },
    ) { pad ->
        Column(Modifier.fillMaxSize().padding(pad)) {
            if (vm.profile?.aksesPerhatian == true) {
                SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth().padding(start = 16.dp, end = 16.dp, top = 12.dp)) {
                    SegmentedButton(selected = mode == 0, onClick = { mode = 0 }, shape = SegmentedButtonDefaults.itemShape(0, 2)) { Text("Semua jemaat") }
                    SegmentedButton(selected = mode == 1, onClick = { mode = 1 }, shape = SegmentedButtonDefaults.itemShape(1, 2)) { Text("Perlu perhatian") }
                }
            }
            if (mode == 1) {
                PerhatianList(vm)
                return@Column
            }
            LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 88.dp)) {
                item {
                    OutlinedTextField(
                        value = cari, onValueChange = { cari = it }, modifier = Modifier.fillMaxWidth().padding(bottom = 8.dp),
                        placeholder = { Text("Cari nama, alias, atau kode") }, leadingIcon = { Icon(Icons.Filled.Search, null) },
                        trailingIcon = { if (loading) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) },
                        singleLine = true, shape = RoundedCornerShape(14.dp),
                        keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Words),
                    )
                    Row(Modifier.padding(bottom = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        FilterChip(selected = perKeluarga, onClick = { perKeluarga = true }, label = { Text("Per keluarga") })
                        FilterChip(selected = !perKeluarga, onClick = { perKeluarga = false }, label = { Text("Per orang") })
                    }
                }
                if (!loading && (if (perKeluarga) kel.isEmpty() else rows.isEmpty())) {
                    item { Text(if (cari.isBlank()) "Belum ada data jemaat." else "Tidak ada jemaat dengan nama itu.", color = Muted, modifier = Modifier.padding(8.dp)) }
                }
                if (perKeluarga) {
                    items(kel, key = { "kk" + it.id }) { f -> KeluargaItem(f, cari.trim()) { vm.openMember(it) } }
                } else {
                    items(rows, key = { it.id }) { m -> MemberRowItem(m) { vm.openMember(m.id) } }
                }
                if (next) {
                    item {
                        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
                            TextButton(enabled = !loading, onClick = { scope.launch { muat(page + 1) } }) { Text("Muat lebih banyak") }
                        }
                    }
                }
            }
        }
    }
}

/** Jemaat aktif yang absen beberapa Minggu berturut-turut: untuk dihubungi / dikunjungi. */
@Composable
private fun PerhatianList(vm: AppViewModel) {
    var rows by remember { mutableStateOf<List<PerhatianRow>?>(null) }
    LaunchedEffect(vm.memberVersion) { rows = vm.perhatian() }
    val r = rows
    LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp)) {
        when {
            r == null -> item { Box(Modifier.fillMaxWidth().padding(32.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator() } }
            r.isEmpty() -> item { Text("Tidak ada jemaat yang perlu perhatian. Puji Tuhan!", color = Muted) }
            else -> item {
                Text("${r.size} jemaat · paling lama tidak hadir di atas", style = MaterialTheme.typography.bodySmall, color = Muted, modifier = Modifier.padding(bottom = 6.dp))
            }
        }
        items(r.orEmpty(), key = { it.id }) { p ->
            Column(Modifier.fillMaxWidth().clickable { vm.openMember(p.id) }.padding(vertical = 10.dp)) {
                Text(p.name, style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold)
                Text(listOfNotNull(p.code, p.region).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
                Text(p.reason, style = MaterialTheme.typography.bodySmall, color = Color(0xFFC62828))
                Text(p.lastSeen?.let { "Terakhir hadir: " + tanggalPendek(it) } ?: "Belum pernah tercatat hadir",
                    style = MaterialTheme.typography.bodySmall, color = Muted)
            }
            HorizontalDivider()
        }
    }
}

/** Kartu satu keluarga: kepala di atas, anggota di bawahnya; nama yang cocok pencarian ditebalkan. */
@Composable
private fun KeluargaItem(f: FamilyGroup, cari: String, onOpen: (Int) -> Unit) {
    OutlinedCard(Modifier.fillMaxWidth().padding(vertical = 5.dp)) {
        Column(Modifier.padding(horizontal = 14.dp, vertical = 8.dp)) {
            Text(listOfNotNull(f.code?.let { "KK $it" }, f.region).joinToString(" · ").ifEmpty { "KK" },
                style = MaterialTheme.typography.labelMedium, color = Muted)
            f.members.forEachIndexed { i, m ->
                if (i > 0) HorizontalDivider()
                val cocok = cari.isNotEmpty() && (m.name.contains(cari, true) || m.code?.contains(cari, true) == true)
                Row(
                    Modifier.fillMaxWidth().clickable { onOpen(m.id) }.padding(start = if (m.isHead) 0.dp else 14.dp, top = 7.dp, bottom = 7.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Column(Modifier.weight(1f)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(m.name, style = if (m.isHead) MaterialTheme.typography.bodyLarge else MaterialTheme.typography.bodyMedium,
                                fontWeight = if (m.isHead || cocok) FontWeight.SemiBold else FontWeight.Normal,
                                color = if (cocok) MaterialTheme.colorScheme.primary else Color.Unspecified, modifier = Modifier.weight(1f, fill = false))
                            if (m.isHead) {
                                Spacer(Modifier.width(6.dp))
                                Icon(Icons.Filled.Star, "Kepala keluarga", tint = GktGold, modifier = Modifier.size(16.dp))
                            }
                            if (m.pasif) {
                                Spacer(Modifier.width(6.dp))
                                Badge("Pasif", MaterialTheme.colorScheme.surfaceVariant, Muted)
                            }
                        }
                        Text(listOfNotNull(m.relation, m.age?.let { "$it th" }, m.code).joinToString(" · "),
                            style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                }
            }
        }
    }
}

@Composable
private fun MemberRowItem(m: MemberRow, onClick: () -> Unit) {
    Row(Modifier.fillMaxWidth().clickable(onClick = onClick).padding(vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(m.name, style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f, fill = false))
                if (m.isHead) {
                    Spacer(Modifier.width(6.dp))
                    Icon(Icons.Filled.Star, "Kepala keluarga", tint = GktGold, modifier = Modifier.size(16.dp))
                }
                if (m.pasif) {
                    Spacer(Modifier.width(6.dp))
                    Badge("Pasif", MaterialTheme.colorScheme.surfaceVariant, Muted)
                }
            }
            val kk = when {
                m.kk == null -> "Belum masuk KK"
                m.isHead -> "${m.kk} · Kepala keluarga"
                else -> "${m.kk} · KK ${m.kepala ?: "-"}"
            }
            Text(listOfNotNull(m.code, kk, m.region).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
        }
    }
    HorizontalDivider()
}
