package com.gktsinai.absensi.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.unit.dp
import com.gktsinai.absensi.AppViewModel
import com.gktsinai.absensi.R

@Composable
fun LoginScreen(vm: AppViewModel, snackbar: @Composable () -> Unit) {
    var server by rememberSaveable { mutableStateOf(vm.store.server) }
    var username by rememberSaveable { mutableStateOf(vm.store.lastUsername) }
    var ingat by rememberSaveable { mutableStateOf(vm.store.ingatSaya) }
    var password by rememberSaveable { mutableStateOf(if (vm.store.ingatSaya) vm.store.savedPassword.orEmpty() else "") }
    var showPass by rememberSaveable { mutableStateOf(false) }
    var showServer by rememberSaveable { mutableStateOf(false) }
    val submit: () -> Unit = { vm.login(server, username, password, ingat) }

    Scaffold(snackbarHost = snackbar) { pad ->
        Box(
            Modifier
                .fillMaxSize()
                .background(Brush.verticalGradient(listOf(GktGreenDark, GktGreen, MaterialTheme.colorScheme.background), endY = 1400f))
                .padding(pad)
                .imePadding(),
            contentAlignment = Alignment.Center,
        ) {
            Column(
                Modifier
                    .widthIn(max = 460.dp)
                    .verticalScroll(rememberScrollState())
                    .padding(20.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
            ) {
                Box(Modifier.size(96.dp).clip(CircleShape).background(Color.White), contentAlignment = Alignment.Center) {
                    Image(painterResource(R.drawable.logo_gkt), contentDescription = null, modifier = Modifier.size(70.dp))
                }
                Spacer(Modifier.height(14.dp))
                Text("Absensi Ibadah", style = MaterialTheme.typography.headlineSmall, color = Color.White, fontWeight = FontWeight.Bold)
                Text("GKT Jemaat Sinai Batu", style = MaterialTheme.typography.bodyMedium, color = Color.White.copy(alpha = .85f))
                Spacer(Modifier.height(24.dp))

                Card(Modifier.fillMaxWidth()) {
                    Column(Modifier.padding(20.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        OutlinedTextField(
                            value = username, onValueChange = { username = it },
                            label = { Text("Username") }, singleLine = true, modifier = Modifier.fillMaxWidth(),
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next),
                        )
                        OutlinedTextField(
                            value = password, onValueChange = { password = it },
                            label = { Text("Password") }, singleLine = true, modifier = Modifier.fillMaxWidth(),
                            visualTransformation = if (showPass) VisualTransformation.None else PasswordVisualTransformation(),
                            trailingIcon = { TextButton(onClick = { showPass = !showPass }) { Text(if (showPass) "Tutup" else "Lihat") } },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
                            keyboardActions = KeyboardActions(onDone = { submit() }),
                        )
                        Row(
                            Modifier.fillMaxWidth().clickable { ingat = !ingat },
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            androidx.compose.material3.Checkbox(checked = ingat, onCheckedChange = { ingat = it })
                            Column {
                                Text("Ingat saya", style = MaterialTheme.typography.bodyLarge)
                                Text("Username & password tersimpan di HP ini", style = MaterialTheme.typography.bodySmall, color = Muted)
                            }
                        }
                        if (showServer) {
                            OutlinedTextField(
                                value = server, onValueChange = { server = it },
                                label = { Text("Alamat server") }, singleLine = true, modifier = Modifier.fillMaxWidth(),
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri),
                            )
                        }
                        Button(onClick = submit, enabled = !vm.busy, modifier = Modifier.fillMaxWidth().height(52.dp)) {
                            if (vm.busy) CircularProgressIndicator(Modifier.size(22.dp), color = Color.White, strokeWidth = 2.dp)
                            else Text("Masuk", fontWeight = FontWeight.SemiBold)
                        }
                        TextButton(onClick = { showServer = !showServer }, modifier = Modifier.align(Alignment.CenterHorizontally)) {
                            Text(if (showServer) "Sembunyikan pengaturan server" else "Pengaturan server", color = Muted)
                        }
                    }
                }
            }
        }
    }
}
