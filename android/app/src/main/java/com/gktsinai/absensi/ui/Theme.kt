package com.gktsinai.absensi.ui

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.unit.Density
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale

val GktGreen = Color(0xFF1F7A4D)
val GktGreenDark = Color(0xFF145C39)
val GktGold = Color(0xFFC9A227)

/** Pengaturan tampilan (disimpan di HP lewat Store): ukuran teks, kontras, tema. */
object Tampilan {
    /** Pengali ukuran teks di atas setelan font HP. */
    var skala by mutableFloatStateOf(1f)
    /** 0 = ikuti HP, 1 = terang, 2 = gelap. */
    var tema by mutableIntStateOf(0)
    /** Teks keterangan lebih gelap/jelas (untuk mata yang kurang awas). */
    var kontras by mutableStateOf(false)

    val pilihanSkala = listOf(0.9f to "Kecil", 1f to "Normal", 1.15f to "Besar", 1.3f to "Sangat besar", 1.5f to "Paling besar")
}

/** Warna teks keterangan: abu-abu, lebih pekat bila mode kontras aktif. */
val Muted: Color
    @Composable get() = MaterialTheme.colorScheme.onSurfaceVariant

private val terang = lightColorScheme(
    primary = GktGreen,
    onPrimary = Color.White,
    primaryContainer = Color(0xFFD6EFE2),
    onPrimaryContainer = GktGreenDark,
    secondary = GktGold,
    onSecondary = Color.White,
    secondaryContainer = Color(0xFFF6EBC6),
    onSecondaryContainer = Color(0xFF5C4A0B),
    background = Color(0xFFF7F8F6),
    surface = Color.White,
    surfaceVariant = Color(0xFFEEF1EE),
    onSurfaceVariant = Color(0xFF6B7280),
    surfaceContainer = Color(0xFFF1F4F1),
    surfaceContainerHigh = Color(0xFFEAEEEA),
)

private val gelap = darkColorScheme(
    primary = Color(0xFF7DD3A8),
    onPrimary = Color(0xFF00391F),
    primaryContainer = GktGreenDark,
    onPrimaryContainer = Color(0xFFD6EFE2),
    secondary = Color(0xFFE5C55A),
    onSecondary = Color(0xFF3B2F00),
    secondaryContainer = Color(0xFF5C4A0B),
    onSecondaryContainer = Color(0xFFF6EBC6),
    background = Color(0xFF111412),
    surface = Color(0xFF181C19),
    surfaceVariant = Color(0xFF252B27),
    onSurfaceVariant = Color(0xFFA3ADA6),
    surfaceContainer = Color(0xFF1E2320),
    surfaceContainerHigh = Color(0xFF262C28),
)

@Composable
fun AbsensiTheme(content: @Composable () -> Unit) {
    val dark = when (Tampilan.tema) { 1 -> false; 2 -> true; else -> isSystemInDarkTheme() }
    var colors = if (dark) gelap else terang
    if (Tampilan.kontras) {
        colors = colors.copy(onSurfaceVariant = if (dark) Color(0xFFDDE3DF) else Color(0xFF2E3530))
    }
    val d = LocalDensity.current
    CompositionLocalProvider(LocalDensity provides Density(d.density, d.fontScale * Tampilan.skala)) {
        MaterialTheme(colorScheme = colors, content = content)
    }
}

private val indo = Locale.forLanguageTag("id-ID")

/** "Minggu, 23 November 2026" */
fun tanggalPanjang(iso: String): String = runCatching {
    LocalDate.parse(iso).format(DateTimeFormatter.ofPattern("EEEE, d MMMM yyyy", indo))
}.getOrDefault(iso)

/** "08.15" dari waktu ISO. */
fun jam(iso: String?): String = iso?.let {
    runCatching { java.time.OffsetDateTime.parse(it).atZoneSameInstant(java.time.ZoneId.systemDefault()).format(DateTimeFormatter.ofPattern("HH.mm")) }.getOrNull()
}.orEmpty()
