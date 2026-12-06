package com.gktsinai.absensi.ui

import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.Button
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilledTonalButton
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.TopAppBarDefaults
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.data.GuestForm
import com.gktsinai.absensi.data.GuestFound
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/** Tamu: cari tamu lama (kunjungan ulang) atau isi data tamu baru. */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
fun GuestScreen(vm: AppViewModel, snackbar: @Composable () -> Unit, onClose: () -> Unit) {
    BackHandler(onBack = onClose)
    val scope = rememberCoroutineScope()
    var q by rememberSaveable { mutableStateOf("") }
    var found by remember { mutableStateOf<List<GuestFound>>(emptyList()) }
    var searching by remember { mutableStateOf(false) }
    var form by remember { mutableStateOf(GuestForm()) }
    var newMode by rememberSaveable { mutableStateOf(false) }
    val sumber = vm.profile?.sumber.orEmpty()

    LaunchedEffect(q) {
        if (q.trim().length < 2) {
            found = emptyList(); return@LaunchedEffect
        }
        delay(300)
        searching = true
        found = vm.searchGuests(q.trim())
        searching = false
    }

    Scaffold(
        snackbarHost = snackbar,
        topBar = {
            TopAppBar(
                title = { Text("Tamu", fontWeight = FontWeight.Bold) },
                navigationIcon = { IconButton(onClick = onClose) { Icon(Icons.Filled.Close, "Tutup") } },
                colors = TopAppBarDefaults.topAppBarColors(
                    containerColor = GktGreen, titleContentColor = Color.White, navigationIconContentColor = Color.White,
                ),
            )
        },
    ) { pad ->
        Column(
            Modifier.fillMaxSize().padding(pad).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            if (!newMode) {
                Text("Pernah datang sebelumnya?", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                OutlinedTextField(
                    value = q, onValueChange = { q = it }, modifier = Modifier.fillMaxWidth(),
                    placeholder = { Text("Cari nama atau nomor HP tamu") },
                    leadingIcon = { Icon(Icons.Filled.Search, null) },
                    trailingIcon = { if (searching) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) },
                    singleLine = true, shape = RoundedCornerShape(14.dp),
                    keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Words),
                )
                found.forEach { g ->
                    OutlinedCard(Modifier.fillMaxWidth()) {
                        Row(Modifier.padding(horizontal = 16.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(g.name, style = MaterialTheme.typography.bodyLarge, fontWeight = FontWeight.SemiBold)
                                val info = listOfNotNull(g.city, g.phone?.let { "HP $it" }, "${g.visits}× datang")
                                Text(info.joinToString(" · "), style = MaterialTheme.typography.bodySmall, color = Muted)
                            }
                            FilledTonalButton(onClick = { scope.launch { if (vm.addGuest(g.id, null)) onClose() } }, enabled = !vm.busy) {
                                Text("Hadir")
                            }
                        }
                    }
                }
                if (q.trim().length >= 2 && !searching && found.isEmpty()) {
                    Text("Belum ada tamu dengan nama itu.", color = Muted)
                }
                HorizontalDivider(Modifier.padding(vertical = 4.dp))
                Button(
                    onClick = { form = GuestForm(name = q.trim().takeIf { it.any(Char::isLetter) }.orEmpty()); newMode = true },
                    modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(14.dp),
                ) { Text("+ Tamu baru", style = MaterialTheme.typography.titleMedium) }
            } else {
                Text("Data tamu baru", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                Field("Nama lengkap *", form.name, KeyboardCapitalization.Words) { form = form.copy(name = it) }
                Field("No. HP / WhatsApp", form.phone, type = KeyboardType.Phone, placeholder = "08…") { form = form.copy(phone = it) }
                Field("Alamat / kota", form.city, KeyboardCapitalization.Words) { form = form.copy(city = it) }
                Field("Datang bersama siapa?", form.cameWith, placeholder = "mis. keluarga, teman, sendiri") { form = form.copy(cameWith = it) }
                if (sumber.isNotEmpty()) {
                    Text("Tahu gereja ini dari mana?", style = MaterialTheme.typography.labelLarge)
                    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        sumber.forEach { (key, label) ->
                            FilterChip(
                                selected = form.source == key,
                                onClick = { form = form.copy(source = if (form.source == key) null else key) },
                                label = { Text(label) },
                            )
                        }
                    }
                }
                Field("Gereja asal (bila ada)", form.originChurch, KeyboardCapitalization.Words) { form = form.copy(originChurch = it) }
                Row(verticalAlignment = Alignment.Top) {
                    Checkbox(checked = form.consent, onCheckedChange = { form = form.copy(consent = it) })
                    Text(
                        "Bersedia dihubungi oleh gereja melalui telepon/WhatsApp. Data hanya dipakai untuk pelayanan gereja (UU No. 27/2022 tentang Pelindungan Data Pribadi).",
                        style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(top = 12.dp),
                    )
                }
                if (vm.profile?.tambahJemaat == true) {
                    Row(verticalAlignment = Alignment.Top) {
                        Checkbox(checked = form.jadikanJemaat, onCheckedChange = { form = form.copy(jadikanJemaat = it) })
                        Column(Modifier.padding(top = 12.dp)) {
                            Text("Masukkan juga ke data jemaat", style = MaterialTheme.typography.bodyMedium, fontWeight = FontWeight.SemiBold)
                            Text(
                                "Tercatat sebagai simpatisan dengan KK baru. Data lain (tanggal lahir, KK, dll.) bisa dilengkapi berikutnya.",
                                style = MaterialTheme.typography.bodySmall, color = Muted,
                            )
                        }
                    }
                }
                Spacer(Modifier.height(4.dp))
                Button(
                    onClick = { scope.launch { if (vm.addGuest(null, form)) onClose() } },
                    enabled = form.name.isNotBlank() && !vm.busy,
                    modifier = Modifier.fillMaxWidth().height(52.dp), shape = RoundedCornerShape(14.dp),
                ) {
                    if (vm.busy) CircularProgressIndicator(Modifier.size(22.dp), color = Color.White, strokeWidth = 2.dp)
                    else Text("Simpan & catat hadir", style = MaterialTheme.typography.titleMedium)
                }
                androidx.compose.material3.TextButton(onClick = { newMode = false }, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                    Text("Kembali ke pencarian tamu")
                }
            }
        }
    }
}

@Composable
private fun Field(
    label: String,
    value: String,
    cap: KeyboardCapitalization = KeyboardCapitalization.Sentences,
    type: KeyboardType = KeyboardType.Text,
    placeholder: String? = null,
    onChange: (String) -> Unit,
) {
    OutlinedTextField(
        value = value, onValueChange = onChange, label = { Text(label) }, singleLine = true,
        placeholder = placeholder?.let { { Text(it) } },
        modifier = Modifier.fillMaxWidth(),
        keyboardOptions = KeyboardOptions(capitalization = cap, keyboardType = type, imeAction = ImeAction.Next),
    )
}
