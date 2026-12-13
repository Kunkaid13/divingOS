package com.divingos.mobile.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.Dive

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DiveDetailScreen(vm: AppViewModel, diveId: Long, onBack: () -> Unit) {
    var dive by remember { mutableStateOf<Dive?>(null) }
    var loaded by remember { mutableStateOf(false) }
    var confirmDelete by remember { mutableStateOf(false) }
    LaunchedEffect(diveId) {
        dive = vm.loadDive(diveId)
        loaded = true
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(dive?.let { "Dive #${it.number}" } ?: "Dive") },
                navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
                actions = { IconButton(onClick = { confirmDelete = true }) { Icon(Icons.Outlined.Delete, "Delete dive") } },
            )
        },
    ) { padding ->
        val d = dive
        if (d == null) {
            Box(Modifier.fillMaxSize().padding(padding), contentAlignment = Alignment.Center) {
                if (loaded) Text("Dive not found.") else CircularProgressIndicator()
            }
            return@Scaffold
        }
        Column(
            Modifier.padding(padding).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Column {
                Text(formatDate(d.startedAt), style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.SemiBold)
                Text(
                    listOf(formatTime(d.startedAt), d.computer).filter { it.isNotEmpty() }.joinToString(" · "),
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }

            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StatTile("Max depth", formatDepth(d.maxDepthM), Modifier.weight(1f))
                StatTile("Duration", formatDuration(d.durationS), Modifier.weight(1f))
                StatTile("Water", formatTemp(d.waterTempC), Modifier.weight(1f))
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StatTile("Avg depth", formatDepth(d.avgDepthM), Modifier.weight(1f))
                StatTile("Start", formatBar(d.startPressureBar), Modifier.weight(1f))
                StatTile("End", formatBar(d.endPressureBar), Modifier.weight(1f))
            }

            SectionCard("Profile") { ProfileChart(d.samples) }

            SectionCard("Gas & conditions") {
                Detail("Gas", d.gasMixes.joinToString(", ") { it.label }.ifEmpty { "—" })
                d.tanks.firstOrNull()?.volumeL?.let { Detail("Cylinder", String.format("%.0f L", it)) }
                Detail("Water type", d.water?.replaceFirstChar { it.uppercase() } ?: "—")
                Detail("Mode", when (d.diveMode) {
                    "oc" -> "Open circuit"
                    "gauge" -> "Gauge"
                    "freedive" -> "Freedive"
                    "ccr" -> "Rebreather (CCR)"
                    "scr" -> "Rebreather (SCR)"
                    else -> "—"
                })
                Detail("Surface temp", formatTemp(d.tempSurfaceC))
                val alarms = d.samples.flatMap { it.events }.distinct()
                if (alarms.isNotEmpty()) Detail("Events", alarms.joinToString(", ") { it.replace('_', ' ') })
            }

            DetailsEditor(d) { site, notes ->
                vm.saveDetails(d.id, site, notes)
                dive = d.copy(site = site.ifBlank { null }, notes = notes.ifBlank { null })
            }

            Text(
                "Imported from ${d.computer}${d.deviceSerial?.let { " (serial $it)" } ?: ""}",
                style = MaterialTheme.typography.labelSmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            Spacer(Modifier.height(24.dp))
        }
    }

    if (confirmDelete) {
        AlertDialog(
            onDismissRequest = { confirmDelete = false },
            title = { Text("Delete this dive?") },
            text = { Text("It is removed from the phone. Importing from the computer again will bring it back.") },
            confirmButton = {
                TextButton(onClick = {
                    confirmDelete = false
                    vm.deleteDive(diveId)
                    onBack()
                }) { Text("Delete") }
            },
            dismissButton = { TextButton(onClick = { confirmDelete = false }) { Text("Cancel") } },
        )
    }
}

@Composable
private fun Detail(label: String, value: String) {
    Row(Modifier.fillMaxWidth()) {
        Text(label, Modifier.weight(1f), color = MaterialTheme.colorScheme.onSurfaceVariant)
        Text(value, fontWeight = FontWeight.Medium)
    }
}

@Composable
private fun DetailsEditor(dive: Dive, onSave: (String, String) -> Unit) {
    var site by remember(dive.id) { mutableStateOf(dive.site.orEmpty()) }
    var notes by remember(dive.id) { mutableStateOf(dive.notes.orEmpty()) }
    val changed = site != dive.site.orEmpty() || notes != dive.notes.orEmpty()
    SectionCard("Site & notes") {
        OutlinedTextField(site, { site = it }, label = { Text("Dive site") }, singleLine = true, modifier = Modifier.fillMaxWidth())
        OutlinedTextField(notes, { notes = it }, label = { Text("Notes") }, minLines = 3, modifier = Modifier.fillMaxWidth())
        Button(onClick = { onSave(site, notes) }, enabled = changed, modifier = Modifier.align(Alignment.End)) { Text("Save") }
    }
}
