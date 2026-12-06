package com.gktsinai.absensi.ui

import android.view.HapticFeedbackConstants
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Clear
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Refresh
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalView
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.text.SpanStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AbsenState
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.R
import androidx.compose.ui.res.painterResource
import com.gktsinai.absensi.data.Cari
import com.gktsinai.absensi.data.GuestItem
import com.gktsinai.absensi.data.Member

private enum class Filter(val label: String) { Semua("Semua"), Hadir("Hadir"), Belum("Belum hadir") }

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AbsenScreen(vm: AppViewModel, st: AbsenState, snackbar: @Composable () -> Unit) {
    BackHandler { vm.closeAbsen() }
    var showGuest by rememberSaveable { mutableStateOf(false) }
    if (showGuest) {
        GuestScreen(vm, snackbar) { showGuest = false }
        return
    }
    var showScan by rememberSaveable { mutableStateOf(false) }
    if (showScan) {
        ScanScreen(vm, st) { showScan = false }
        return
    }

    Scaffold(
        snackbarHost = snackbar,
        topBar = {
            TopAppBar(
                navigationIcon = { IconButton(onClick = { vm.closeAbsen() }) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Kembali") } },
                title = {
                    Column {
                        Text(st.info.title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                        Text(tanggalPanjang(st.info.date), style = MaterialTheme.typography.bodySmall, color = Color.White.copy(alpha = .85f))
                    }
                },
                actions = {
                    if (!st.info.countOnly) {
                        TextButton(onClick = { showScan = true }, enabled = st.members.isNotEmpty()) {
                            Icon(painterResource(R.drawable.ic_qr_scan), null, tint = Color.White, modifier = Modifier.size(20.dp))
                            Spacer(Modifier.width(4.dp))
                            Text("Scan", color = Color.White, fontWeight = FontWeight.SemiBold)
                        }
                        TextButton(onClick = { showGuest = true }) {
                            Icon(Icons.Filled.Add, null, tint = Color.White)
                            Text("Tamu", color = Color.White, fontWeight = FontWeight.SemiBold)
                        }
                    }
                    IconButton(onClick = { vm.reload() }) { Icon(Icons.Filled.Refresh, "Perbarui") }
                },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = GktGreen, titleContentColor = Color.White,
                    navigationIconContentColor = Color.White, actionIconContentColor = Color.White,
                ),
            )
        },
    ) { pad ->
        Column(Modifier.fillMaxSize().padding(pad).imePadding()) {
            if (st.info.countOnly) {
                CountOnly(vm, st)
            } else if (st.loading && st.members.isEmpty()) {
                Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        CircularProgressIndicator()
                        Spacer(Modifier.height(12.dp))
                        Text("Mengunduh daftar jemaat…", color = Muted)
                    }
                }
            } else {
                MemberList(vm, st)
            }
        }
    }
}

@Composable
private fun SyncBar(st: AbsenState) {
    val (bg, fg, text) = when {
        !st.online -> Triple(Color(0xFFFDECEC), Color(0xFFB42318), "Offline · ${st.pending} centang tersimpan di HP, dikirim otomatis saat online")
        st.pending > 0 -> Triple(MaterialTheme.colorScheme.secondaryContainer, MaterialTheme.colorScheme.onSecondaryContainer, "Mengirim ${st.pending} centang…")
        else -> Triple(MaterialTheme.colorScheme.primaryContainer, MaterialTheme.colorScheme.onPrimaryContainer, "Tersinkron dengan server")
    }
    Surface(color = bg, modifier = Modifier.fillMaxWidth()) {
        Text(text, color = fg, style = MaterialTheme.typography.labelMedium, modifier = Modifier.padding(horizontal = 16.dp, vertical = 6.dp))
    }
}

@Composable
private fun MemberList(vm: AppViewModel, st: AbsenState) {
    var query by rememberSaveable { mutableStateOf("") }
    var filter by rememberSaveable { mutableStateOf(Filter.Semua) }
    var hapusTamu by remember { mutableStateOf<GuestItem?>(null) }
    val view = LocalView.current
    val listState = rememberLazyListState()

    val hadirCount = st.present.size + st.guests.size
    val byFamily = remember(st.members) { st.members.filter { it.familyId != null }.groupBy { it.familyId!! } }
    val tokens = remember(query) { Cari.kata(query) }
    val pass = { m: Member ->
        when (filter) {
            Filter.Semua -> true
            Filter.Hadir -> st.present.containsKey(m.id)
            Filter.Belum -> !st.present.containsKey(m.id) && !st.others.containsKey(m.id)
        }
    }
    // Jemaat yang cocok dengan pencarian (persis, bunyi, atau inisial) + filter; yang paling cocok di atas.
    val matched = remember(st.members, st.present, st.others, tokens, filter) {
        if (tokens.isEmpty()) return@remember st.members.filter(pass)
        st.members.mapNotNull { m -> if (pass(m)) Cari.peringkat(m, tokens)?.let { m to it } else null }
            .sortedBy { it.second }.map { it.first }
    }
    // Daftar "Hadir" tanpa pencarian: urut waktu datang. Selain itu: dikelompokkan per keluarga (kotak).
    val flat = filter == Filter.Hadir && tokens.isEmpty()
    val groups = remember(matched, flat, byFamily) {
        if (flat) return@remember emptyList()
        matched.map { it.familyId ?: -it.id }.distinct().map { fid ->
            if (fid < 0) {
                FamilyGroup("m${-fid}", null, null, matched.filter { it.id == -fid })
            } else {
                val anggota = byFamily[fid].orEmpty().filter(pass)
                    .sortedBy { if (it.name == it.familyHead) 0 else 1 }
                FamilyGroup("f$fid", anggota.firstOrNull()?.familyHead, anggota.firstOrNull()?.familyCode, anggota)
            }
        }
    }
    val flatRows = remember(matched, flat) { if (flat) matched.sortedByDescending { st.present[it.id] } else emptyList() }
    LaunchedEffect(query, filter) { listState.scrollToItem(0) }

    val tap = { m: Member ->
        if (vm.toggle(m)) view.performHapticFeedback(HapticFeedbackConstants.VIRTUAL_KEY)
    }
    val tapAll = { members: List<Member> ->
        if (vm.checkAll(members) > 0) view.performHapticFeedback(HapticFeedbackConstants.LONG_PRESS)
    }

    SyncBar(st)
    Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
        Column(Modifier.weight(1f)) {
            Text("$hadirCount hadir", style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold, color = GktGreenDark)
            val extra = listOfNotNull(
                "dari ${st.members.size} jemaat",
                st.guests.size.takeIf { it > 0 }?.let { "$it tamu" },
                st.others.size.takeIf { it > 0 }?.let { "$it di kebaktian lain" },
            )
            Text(extra.joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
        }
    }
    OutlinedTextField(
        value = query, onValueChange = { query = it },
        modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp),
        placeholder = { Text("Cari nama, keluarga, atau kode…") },
        leadingIcon = { Icon(Icons.Filled.Search, null) },
        trailingIcon = { if (query.isNotEmpty()) IconButton(onClick = { query = "" }) { Icon(Icons.Filled.Clear, "Hapus") } },
        singleLine = true,
        shape = RoundedCornerShape(14.dp),
        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Text, imeAction = ImeAction.Done),
        // Enter saat hanya 1 nama cocok: langsung centang, lalu kosongkan untuk nama berikutnya.
        keyboardActions = KeyboardActions(onDone = {
            matched.singleOrNull()?.let { tap(it); query = "" }
        }),
    )
    Row(Modifier.padding(horizontal = 16.dp, vertical = 6.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        Filter.entries.forEach { f ->
            val n = when (f) {
                Filter.Semua -> null
                Filter.Hadir -> st.present.size
                Filter.Belum -> st.members.count { !st.present.containsKey(it.id) && !st.others.containsKey(it.id) }
            }
            FilterChip(selected = filter == f, onClick = { filter = f }, label = { Text(if (n != null) "${f.label} ($n)" else f.label) })
        }
    }
    HorizontalDivider()

    LazyColumn(state = listState, modifier = Modifier.fillMaxSize(), contentPadding = PaddingValues(bottom = 24.dp)) {
        if (filter == Filter.Hadir && query.isBlank() && st.guests.isNotEmpty()) {
            item(key = "tamu-h") { SectionHead("Tamu (${st.guests.size})") }
            items(st.guests, key = { "g${it.id}-${it.name}" }) { g ->
                Row(Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 10.dp), verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(g.name, style = MaterialTheme.typography.bodyLarge)
                        Text("Tamu · ${jam(g.at)}", style = MaterialTheme.typography.bodySmall, color = Muted)
                    }
                    if (g.id != null) IconButton(onClick = { hapusTamu = g }) { Icon(Icons.Filled.Close, "Hapus tamu", tint = Muted) }
                }
            }
            item(key = "jemaat-h") { SectionHead("Jemaat (${st.present.size})") }
        }
        if (flat) {
            items(flatRows, key = { it.id }) { m ->
                MemberRow(m, st.present[m.id], st.others[m.id], onClick = { tap(m) })
                HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant.copy(alpha = .5f))
            }
        } else {
            items(groups, key = { it.key }) { g ->
                FamilyCard(g, st, tokens, onTap = tap, onAll = tapAll)
            }
        }
        if (matched.isEmpty()) {
            item(key = "kosong") {
                Text(
                    if (query.isNotBlank()) "Tidak ada jemaat dengan nama \"$query\".\nTamu baru? Tekan Tamu di atas." else "Belum ada data.",
                    color = Muted, modifier = Modifier.fillMaxWidth().padding(32.dp),
                )
            }
        }
    }

    hapusTamu?.let { g ->
        AlertDialog(
            onDismissRequest = { hapusTamu = null },
            title = { Text("Hapus tamu?") },
            text = { Text("${g.name} akan dihapus dari daftar hadir sesi ini.") },
            confirmButton = { TextButton(onClick = { vm.removeGuest(g); hapusTamu = null }) { Text("Hapus") } },
            dismissButton = { TextButton(onClick = { hapusTamu = null }) { Text("Batal") } },
        )
    }
}

private data class FamilyGroup(val key: String, val head: String?, val code: String?, val members: List<Member>)

/** Satu kotak keluarga: kepala keluarga di atas, anggota di bawahnya, plus tombol centang semua. */
@Composable
private fun FamilyCard(g: FamilyGroup, st: AbsenState, tokens: List<Cari.Kata>, onTap: (Member) -> Unit, onAll: (List<Member>) -> Unit) {
    val belum = g.members.count { !st.present.containsKey(it.id) && !st.others.containsKey(it.id) }
    val hadir = g.members.count { st.present.containsKey(it.id) }
    OutlinedCard(
        Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 5.dp),
        shape = RoundedCornerShape(14.dp),
    ) {
        if (g.head != null && g.members.size > 1) {
            Row(
                Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.surfaceContainer).padding(start = 16.dp, end = 8.dp, top = 6.dp, bottom = 6.dp),
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Column(Modifier.weight(1f)) {
                    Text(sorot("Keluarga ${g.head}", tokens), style = MaterialTheme.typography.labelLarge, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(sorot(listOfNotNull(g.code, "$hadir/${g.members.size} hadir").joinToString(" · "), tokens), style = MaterialTheme.typography.labelSmall, color = Muted)
                }
                if (belum > 0) {
                    TextButton(onClick = { onAll(g.members) }) { Text("Centang semua ($belum)", fontWeight = FontWeight.SemiBold) }
                }
            }
        }
        g.members.forEachIndexed { i, m ->
            if (i > 0) HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant.copy(alpha = .5f))
            val cocok = tokens.isNotEmpty() && Cari.peringkat(m, tokens) != null
            MemberRow(m, st.present[m.id], st.others[m.id], tokens = if (cocok) tokens else emptyList(), inFamily = g.members.size > 1, onClick = { onTap(m) })
        }
    }
}

private val Sorotan = SpanStyle(background = GktGold.copy(alpha = .38f), fontWeight = FontWeight.Bold, color = GktGreenDark)

/** Teks dengan bagian yang cocok pencarian diberi latar emas. */
private fun sorot(teks: String, tokens: List<Cari.Kata>): AnnotatedString = buildAnnotatedString {
    append(teks)
    Cari.rentang(teks, tokens).forEach { r -> addStyle(Sorotan, r.first, r.last + 1) }
}

@Composable
private fun SectionHead(text: String) {
    Text(
        text.uppercase(), style = MaterialTheme.typography.labelMedium, color = Muted, fontWeight = FontWeight.SemiBold,
        modifier = Modifier.fillMaxWidth().background(MaterialTheme.colorScheme.surfaceContainer).padding(horizontal = 16.dp, vertical = 6.dp),
    )
}

@Composable
private fun MemberRow(
    m: Member,
    hadirAt: String?,
    otherKebaktian: String?,
    tokens: List<Cari.Kata> = emptyList(),
    inFamily: Boolean = false,
    onClick: () -> Unit,
) {
    val hadir = hadirAt != null
    val highlight = tokens.isNotEmpty()
    Row(
        Modifier
            .fillMaxWidth()
            .background(if (hadir) MaterialTheme.colorScheme.primaryContainer.copy(alpha = .45f) else Color.Transparent)
            .clickable(onClick = onClick)
            .padding(horizontal = 16.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Column(Modifier.weight(1f)) {
            Text(
                sorot(m.name + (m.alias?.let { " ($it)" } ?: ""), tokens),
                style = MaterialTheme.typography.bodyLarge, fontWeight = if (hadir || highlight) FontWeight.SemiBold else FontWeight.Normal,
                maxLines = 1, overflow = TextOverflow.Ellipsis,
            )
            // Di dalam kotak keluarga, nama KK sudah tampil di judul kotak.
            val kk = if (inFamily) null else m.familyHead?.takeIf { it != m.name }?.let { "KK $it" }
            val info = listOfNotNull(m.code, kk, m.region, if (m.pasif) "pasif" else null)
            Text(sorot(info.joinToString(" · "), tokens), style = MaterialTheme.typography.bodySmall, color = Muted, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        Spacer(Modifier.width(8.dp))
        when {
            hadir -> Column(horizontalAlignment = Alignment.CenterHorizontally) {
                Box(Modifier.size(34.dp).clip(CircleShape).background(GktGreen), contentAlignment = Alignment.Center) {
                    Icon(Icons.Filled.Check, "Hadir", tint = Color.White, modifier = Modifier.size(22.dp))
                }
                Text(jam(hadirAt), style = MaterialTheme.typography.labelSmall, color = Muted)
            }
            otherKebaktian != null -> Surface(color = MaterialTheme.colorScheme.secondaryContainer, shape = RoundedCornerShape(8.dp)) {
                Text(otherKebaktian, style = MaterialTheme.typography.labelMedium, modifier = Modifier.padding(horizontal = 8.dp, vertical = 4.dp))
            }
            else -> Box(
                Modifier.size(34.dp).clip(CircleShape).background(MaterialTheme.colorScheme.surfaceVariant),
            )
        }
    }
}

@Composable
private fun CountOnly(vm: AppViewModel, st: AbsenState) {
    var text by rememberSaveable(st.manualCount) { mutableStateOf(st.manualCount?.toString().orEmpty()) }
    Column(Modifier.fillMaxSize().padding(16.dp), verticalArrangement = Arrangement.spacedBy(14.dp)) {
        Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer), modifier = Modifier.fillMaxWidth()) {
            Column(Modifier.padding(20.dp)) {
                Text("Ibadah ini dicatat jumlahnya saja.", color = MaterialTheme.colorScheme.onPrimaryContainer)
                Text("Tersimpan: ${st.manualCount ?: "-"} orang", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = GktGreenDark)
            }
        }
        OutlinedTextField(
            value = text, onValueChange = { v -> text = v.filter { it.isDigit() }.take(6) },
            label = { Text("Jumlah hadir") }, singleLine = true, modifier = Modifier.fillMaxWidth(),
            textStyle = MaterialTheme.typography.headlineMedium,
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number, imeAction = ImeAction.Done),
        )
        Button(
            onClick = { text.toIntOrNull()?.let { vm.saveCount(it) } },
            enabled = text.toIntOrNull() != null && !vm.busy,
            modifier = Modifier.fillMaxWidth().height(56.dp), shape = RoundedCornerShape(14.dp),
        ) { Text("Simpan", style = MaterialTheme.typography.titleMedium) }
    }
}
