package com.divingos.mobile.ui

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

// Same tokens as the website (public/assets/css/base.css), which is dark only.
private val Ocean = darkColorScheme(
    primary = Color(0xFF9384FF),
    onPrimary = Color(0xFF0A0B2E),
    primaryContainer = Color(0xFF2A2A78),
    onPrimaryContainer = Color(0xFFEEF1FF),
    secondary = Color(0xFFFFC768),
    onSecondary = Color(0xFF1F1500),
    secondaryContainer = Color(0xFF2A2A78),
    onSecondaryContainer = Color(0xFFEEF1FF),
    tertiary = Color(0xFF43DBA4),
    onTertiary = Color(0xFF00201A),
    background = Color(0xFF050A26),
    onBackground = Color(0xFFEEF1FF),
    surface = Color(0xFF0F1744),
    onSurface = Color(0xFFEEF1FF),
    surfaceVariant = Color(0xFF131C52),
    onSurfaceVariant = Color(0xFF9BA4D6),
    outline = Color(0xFF3A4584),
    outlineVariant = Color(0xFF263068),
    error = Color(0xFFFF7189),
    onError = Color(0xFF2A0008),
    errorContainer = Color(0xFF4A1830),
    surfaceContainerLowest = Color(0xFF02040F),
    surfaceContainerLow = Color(0xFF0A1136),
    surfaceContainer = Color(0xFF0A1136),
    surfaceContainerHigh = Color(0xFF131C52),
    surfaceContainerHighest = Color(0xFF1A2462),
    surfaceTint = Color(0xFF9384FF),
)

@Composable
fun DivingOsTheme(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = Ocean, content = content)
}
