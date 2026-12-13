package com.divingos.mobile.ui

import java.time.LocalDateTime
import java.time.format.DateTimeFormatter
import java.util.Locale

private val dateFormat = DateTimeFormatter.ofPattern("EEE d MMM yyyy", Locale.getDefault())
private val timeFormat = DateTimeFormatter.ofPattern("HH:mm", Locale.getDefault())

fun formatDate(value: LocalDateTime?): String = value?.format(dateFormat) ?: "Unknown date"
fun formatTime(value: LocalDateTime?): String = value?.format(timeFormat) ?: ""

fun formatDepth(m: Double?): String = m?.let { String.format(Locale.getDefault(), "%.1f m", it) } ?: "—"
// Logbook apps use sentinels such as -300 for "no reading"; never show an impossible water temperature.
fun formatTemp(c: Double?): String = c?.takeIf { it in -3.0..45.0 }?.let { String.format(Locale.getDefault(), "%.0f °C", it) } ?: "—"
fun formatBar(bar: Double?): String = bar?.let { String.format(Locale.getDefault(), "%.0f bar", it) } ?: "—"

fun formatDuration(seconds: Int?): String {
    if (seconds == null) return "—"
    val m = seconds / 60
    return if (m >= 60) "${m / 60} h ${m % 60} min" else "$m min"
}
