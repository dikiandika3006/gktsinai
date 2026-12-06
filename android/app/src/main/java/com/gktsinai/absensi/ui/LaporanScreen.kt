package com.gktsinai.absensi.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedCard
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
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.data.LapJemaat
import com.gktsinai.absensi.data.LapSesiDetail
import com.gktsinai.absensi.data.Laporan
import kotlinx.coroutines.delay
import java.time.LocalDate

/** Periode laporan: label + jumlah hari ke belakang. */
private val PERIODE = listOf("4 minggu" to 28L, "3 bulan" to 91L, "6 bulan" to 182L, "1 tahun" to 365L)

/** Laporan kedatangan: per sesi (siapa saja yang hadir) dan per jemaat (persentase hadir). */
@Composable
fun LaporanScreen(vm: AppViewModel, snackbar: @Composable () -> Unit) {
    val types = vm.profile?.types.orEmpty()
    var periode by rememberSaveable { mutableIntStateOf(0) }
    var jenis by rememberSaveable { mutableStateOf(types.firstOrNull { it.umum }?.id) }
    var mode by rememberSaveable { mutableIntStateOf(0) } // 0 = per sesi, 1 = per jemaat
    var sesiId by rememberSaveable { mutableStateOf<Int?>(null) }
    var reload by remember { mutableIntStateOf(0) }

    val sampai = LocalDate.now().toString()
    val dari = LocalDate.now().minusDays(PERIODE[periode].second).toString()

    sesiId?.let { id ->
        SesiDetailScreen(vm, id, snackbar) { sesiId = null }
        return
    }

    Scaffold(
        snackbarHost = snackbar,
        contentWindowInsets = WindowInsets(0),
        topBar = {
            GktTopBar("Laporan Kedatangan", "${tanggalPendek(dari)} – ${tanggalPendek(sampai)}") {
                IconButton(onClick = { reload++ }) { Icon(Icons.Filled.Refresh, "Muat ulang") }
            }
        },
    ) { pad ->
        Column(Modifier.fillMaxSize().padding(pad)) {
            Column(Modifier.padding(horizontal = 16.dp, vertical = 10.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                SingleChoiceSegmentedButtonRow(Modifier.fillMaxWidth()) {
                    listOf("Per ibadah", "Per jemaat").forEachIndexed { i, label ->
                        SegmentedButton(selected = mode == i, onClick = { mode = i }, shape = SegmentedButtonDefaults.itemShape(i, 2)) { Text(label) }
                    }
                }
                LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(PERIODE.size) { i ->
                        FilterChip(selected = periode == i, onClick = { periode = i }, label = { Text(PERIODE[i].first) })
                    }
                }
                LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    item { FilterChip(selected = jenis == null, onClick = { jenis = null }, label = { Text("Semua ibadah") }) }
                    items(types, key = { it.id }) { t ->
                        FilterChip(selected = jenis == t.id, onClick = { jenis = t.id }, label = { Text(t.name) })
                    }
                }
            }
            HorizontalDivider()
            if (mode == 0) {
                PerSesi(vm, dari, sampai, jenis, reload) { sesiId = it }
            } else {
                PerJemaat(vm, dari, sampai, jenis, reload)
            }
        }
    }
}

@Composable
private fun Loading() {
    Box(Modifier.fillMaxWidth().padding(32.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
}

@Composable
private fun PerSesi(vm: AppViewModel, dari: String, sampai: String, jenis: Int?, reload: Int, onOpen: (Int) -> Unit) {
    var data by remember { mutableStateOf<Laporan?>(null) }
    var loading by remember { mutableStateOf(true) }
    LaunchedEffect(dari, jenis, reload) {
        loading = true
        data = vm.laporan(dari, sampai, jenis)
        loading = false
    }
    val d = data
    LazyColumn(contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
        if (d != null) {
            item {
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                    StatBox(d.sesi.size.toString(), "ibadah", Modifier.weight(1f))
                    StatBox(if (d.rata % 1.0 == 0.0) d.rata.toInt().toString() else d.rata.toString(), "rata-rata hadir", Modifier.weight(1f))
                    StatBox(d.tamu.toString(), "kehadiran tamu", Modifier.weight(1f))
                }
            }
        }
        if (loading && d == null) item { Loading() }
        if (d != null && d.sesi.isEmpty()) item { Text("Belum ada ibadah tercatat di periode ini.", color = Muted) }
        items(d?.sesi.orEmpty(), key = { it.id }) { s ->
            OutlinedCard(onClick = { onOpen(s.id) }, modifier = Modifier.fillMaxWidth()) {
                Row(Modifier.padding(horizontal = 16.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(tanggalPendek(s.date), style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
                        Text(s.judul, style = MaterialTheme.typography.bodyMedium)
                        val rinci = if (s.manual != null && s.jemaat + s.tamu == 0) "jumlah dicatat manual" else "${s.jemaat} jemaat · ${s.tamu} tamu"
                        Text(rinci, style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                    Column(horizontalAlignment = Alignment.End) {
                        Text(s.total.toString(), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold, color = GktGreen)
                        Text("hadir", style = MaterialTheme.typography.labelSmall, color = Muted)
                    }
                }
            }
        }
    }
}

@Composable
private fun PerJemaat(vm: AppViewModel, dari: String, sampai: String, jenis: Int?, reload: Int) {
    var cari by rememberSaveable { mutableStateOf("") }
    var tertinggi by rememberSaveable { mutableStateOf(false) }
    var hasil by remember { mutableStateOf<Pair<Int, List<LapJemaat>>?>(null) }
    var loading by remember { mutableStateOf(true) }
    LaunchedEffect(dari, jenis, cari, tertinggi, reload) {
        if (cari.isNotEmpty()) delay(350)
        loading = true
        hasil = vm.laporanJemaat(dari, sampai, jenis, cari.trim(), tertinggi)
        loading = false
    }
    val n = hasil?.first ?: 0
    LazyColumn(contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        item {
            OutlinedTextField(
                value = cari, onValueChange = { cari = it }, modifier = Modifier.fillMaxWidth(),
                placeholder = { Text("Cari nama jemaat") }, leadingIcon = { Icon(Icons.Filled.Search, null) },
                trailingIcon = { if (loading) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) },
                singleLine = true, shape = RoundedCornerShape(14.dp),
                keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Words),
            )
        }
        item {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("Jemaat aktif · dari $n ibadah", color = Muted, style = MaterialTheme.typography.bodySmall, modifier = Modifier.weight(1f))
                TextButton(onClick = { tertinggi = !tertinggi }) { Text(if (tertinggi) "Urut: paling rajin" else "Urut: paling jarang") }
            }
        }
        if (loading && hasil == null) item { Loading() }
        if (hasil?.second?.isEmpty() == true) item { Text("Tidak ada jemaat.", color = Muted) }
        items(hasil?.second.orEmpty(), key = { it.id }) { r ->
            Column(
                Modifier.fillMaxWidth().clickable { vm.openMember(r.id) }.padding(vertical = 6.dp),
                verticalArrangement = Arrangement.spacedBy(4.dp),
            ) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(r.name, style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold)
                        Text(listOfNotNull(r.code, r.region).joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                    Column(horizontalAlignment = Alignment.End) {
                        Text("${r.pct}%", fontWeight = FontWeight.Bold, color = warnaPersen(r.pct))
                        Text("${r.hadir}/$n", style = MaterialTheme.typography.labelSmall, color = Muted)
                    }
                }
                LinearProgressIndicator(
                    progress = { r.pct / 100f }, modifier = Modifier.fillMaxWidth().height(5.dp),
                    color = warnaPersen(r.pct), trackColor = MaterialTheme.colorScheme.surfaceVariant, drawStopIndicator = {},
                )
            }
        }
    }
}

fun warnaPersen(p: Int) = when {
    p >= 75 -> GktGreen
    p >= 40 -> GktGold
    else -> androidx.compose.ui.graphics.Color(0xFFC62828)
}

/** Siapa saja yang hadir di satu ibadah. */
@Composable
private fun SesiDetailScreen(vm: AppViewModel, id: Int, snackbar: @Composable () -> Unit, onBack: () -> Unit) {
    BackHandler(onBack = onBack)
    var d by remember { mutableStateOf<LapSesiDetail?>(null) }
    var loading by remember { mutableStateOf(true) }
    LaunchedEffect(id) {
        d = vm.laporanSesi(id)
        loading = false
    }
    Scaffold(
        snackbarHost = snackbar,
        contentWindowInsets = WindowInsets(0),
        topBar = { GktTopBar(d?.judul ?: "Daftar hadir", d?.let { tanggalPanjang(it.date) }, onBack = onBack) },
    ) { pad ->
        LazyColumn(Modifier.fillMaxSize().padding(pad), contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp)) {
            if (loading) item { Loading() }
            d?.let { s ->
                item {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.padding(bottom = 12.dp)) {
                        StatBox(s.jemaat.size.toString(), "jemaat", Modifier.weight(1f))
                        StatBox(s.tamu.size.toString(), "tamu", Modifier.weight(1f))
                        s.manual?.let { StatBox(it.toString(), "jumlah manual", Modifier.weight(1f)) }
                    }
                }
                if (s.jemaat.isEmpty() && s.tamu.isEmpty()) item { Text("Belum ada yang tercatat hadir.", color = Muted) }
                if (s.jemaat.isNotEmpty()) item { SectionLabel("Jemaat (${s.jemaat.size})", Modifier.padding(vertical = 6.dp)) }
                items(s.jemaat, key = { "j${it.id}" }) { h -> HadirRow(h) { h.id?.let(vm::openMember) } }
                if (s.tamu.isNotEmpty()) item { SectionLabel("Tamu (${s.tamu.size})", Modifier.padding(top = 14.dp, bottom = 6.dp)) }
                items(s.tamu) { h -> HadirRow(h, null) }
            }
        }
    }
}

@Composable
private fun HadirRow(h: com.gktsinai.absensi.data.Hadirin, onClick: (() -> Unit)?) {
    Row(
        Modifier.fillMaxWidth().then(if (onClick != null) Modifier.clickable(onClick = onClick) else Modifier).padding(vertical = 8.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Text(h.name, style = MaterialTheme.typography.bodyLarge)
            h.sub?.let { Text(it, style = MaterialTheme.typography.bodySmall, color = Muted) }
        }
        Text(jam(h.at), color = Muted, style = MaterialTheme.typography.bodySmall)
    }
    HorizontalDivider()
}
