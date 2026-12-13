package com.divingos.mobile.ui

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

// Same tokens as the website (public/assets/css/base.css).
private val Light = lightColorScheme(
    primary = Color(0xFF0A5A78),
    onPrimary = Color.White,
    primaryContainer = Color(0xFFEAF4F7),
    onPrimaryContainer = Color(0xFF0B2530),
    secondary = Color(0xFFE2703A),
    onSecondary = Color.White,
    secondaryContainer = Color(0xFFFDECE2),
    background = Color(0xFFEEF5F6),
    onBackground = Color(0xFF0B2530),
    surface = Color.White,
    onSurface = Color(0xFF0B2530),
    surfaceVariant = Color(0xFFF4FAFB),
    onSurfaceVariant = Color(0xFF527180),
    outline = Color(0xFFCFE1E6),
    error = Color(0xFFB23A2E),
    errorContainer = Color(0xFFFBE8E4),
    // Container roles default to Material's purple tints; keep them on-brand.
    surfaceContainerLowest = Color.White,
    surfaceContainerLow = Color(0xFFF4FAFB),
    surfaceContainer = Color(0xFFEAF4F7),
    surfaceContainerHigh = Color(0xFFE3EFF2),
    surfaceContainerHighest = Color(0xFFDCEAEE),
    surfaceTint = Color(0xFF0A5A78),
)

private val Dark = darkColorScheme(
    primary = Color(0xFF4FC3E0),
    onPrimary = Color(0xFF04141A),
    primaryContainer = Color(0xFF0F2C35),
    onPrimaryContainer = Color(0xFFE7F3F5),
    secondary = Color(0xFFF0895A),
    onSecondary = Color(0xFF04141A),
    secondaryContainer = Color(0xFF2C1912),
    background = Color(0xFF061318),
    onBackground = Color(0xFFE7F3F5),
    surface = Color(0xFF0E222B),
    onSurface = Color(0xFFE7F3F5),
    surfaceVariant = Color(0xFF0A1B22),
    onSurfaceVariant = Color(0xFF8FB0BA),
    outline = Color(0xFF1E3844),
    error = Color(0xFFF08A7E),
    errorContainer = Color(0xFF3A1611),
    surfaceContainerLowest = Color(0xFF04141A),
    surfaceContainerLow = Color(0xFF0A1B22),
    surfaceContainer = Color(0xFF0E222B),
    surfaceContainerHigh = Color(0xFF132A34),
    surfaceContainerHighest = Color(0xFF18323D),
    surfaceTint = Color(0xFF4FC3E0),
)

@Composable
fun DivingOsTheme(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = if (isSystemInDarkTheme()) Dark else Light, content = content)
}
