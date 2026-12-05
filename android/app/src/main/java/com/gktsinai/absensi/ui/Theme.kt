package com.gktsinai.absensi.ui

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale

val GktGreen = Color(0xFF1F7A4D)
val GktGreenDark = Color(0xFF145C39)
val GktGold = Color(0xFFC9A227)
val Muted = Color(0xFF6B7280)

private val colors = lightColorScheme(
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
    surfaceContainer = Color(0xFFF1F4F1),
    surfaceContainerHigh = Color(0xFFEAEEEA),
)

@Composable
fun AbsensiTheme(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = colors, content = content)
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
