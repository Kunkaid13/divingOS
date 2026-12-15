package com.divingos.mobile.ui

import androidx.compose.foundation.clickable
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
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.Dive
import com.divingos.mobile.data.Forms

private val LOGBOOK_FIELDS = setOf("dive_type", "access_type", "entry_method", "buddy", "dive_master", "air_temp_c", "visibility_m", "current", "swell", "surface_conditions", "ppo2")

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DiveDetailScreen(vm: AppViewModel, planner: PlannerViewModel, diveId: Long, onBack: () -> Unit, navigate: (String) -> Unit) {
    val version by planner.version.collectAsState()
    val species = rememberData(planner, diveId) { diveSpecies(diveId) }.orEmpty()
    val gear = rememberData(planner, diveId) { diveGear(diveId) }.orEmpty()
    var dive by remember { mutableStateOf<Dive?>(null) }
    var loaded by remember { mutableStateOf(false) }
    var confirmDelete by remember { mutableStateOf(false) }
    LaunchedEffect(diveId, version) {
        dive = vm.loadDive(diveId)
        loaded = true
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(dive?.let { "Dive #${it.number}" } ?: "Dive") },
                navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
                actions = {
                    IconButton(onClick = { navigate("dive-edit/$diveId") }) { Icon(Icons.Outlined.Edit, "Edit dive") }
                    IconButton(onClick = { confirmDelete = true }) { Icon(Icons.Outlined.Delete, "Delete dive") }
                },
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
                    listOf(d.site.orEmpty(), if (d.hasTime) formatTime(d.startedAt) else "", d.computer).filter { it.isNotEmpty() }.joinToString(" · "),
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

            if (!d.isManual) SectionCard("Profile") { ProfileChart(d.samples) }

            SectionCard("Gas & conditions") {
                Detail("Gas", d.extra.str("gas_type")?.let { g -> if (g == "Nitrox") "Nitrox ${d.oxygenPercent ?: ""}".trim() else g } ?: d.breathableMixes.joinToString(", ") { it.label }.ifEmpty { "—" })
                d.cylinderSize?.let { Detail("Cylinder", "${FormState.number(it)} ${if (d.cylinderUnit == "cuft") "cu ft" else "L"}") }
                d.sacLpm?.let { Detail("Air use (SAC)", String.format("%.1f L/min", it)) }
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

            val typed = Forms.DIVE.filter { it.key in LOGBOOK_FIELDS }
            if (hasAny(typed, d.extra) || d.notes != null) {
                SectionCard("Logbook") {
                    RecordDetails(typed, d.extra, planner.currency)
                    LabelValue("Notes", d.notes)
                }
            } else {
                OutlinedButton(onClick = { navigate("dive-edit/$diveId") }, modifier = Modifier.fillMaxWidth()) { Text("Add site, buddy, conditions and notes") }
            }
            d.extra.long("dive_site_id")?.let { site -> TextButton(onClick = { navigate("site/$site") }) { Text("Open ${d.site}") } }
            if (species.isNotEmpty()) {
                SectionCard("Species seen") {
                    species.forEach { s -> Text(s.str("common_name").orEmpty(), Modifier.fillMaxWidth().clickable { navigate("species/${s.id}") }.padding(vertical = 4.dp)) }
                }
            }
            if (gear.isNotEmpty()) {
                SectionCard("Gear used") {
                    gear.forEach { g -> Text("${g.str("equipment_type")}: ${listOfNotNull(g.str("manufacturer"), g.str("model")).joinToString(" ")}".removeSuffix(": ")) }
                }
            }
            SignaturesCard(planner, d)

            Text(
                if (d.isManual) "Logged by hand" else "Imported from ${d.computer}${d.deviceSerial?.let { " (serial $it)" } ?: ""}",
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
            text = { Text("It is removed from the phone, with its sightings and signatures. A dive from a computer can be imported again; one logged by hand can't.") },
            confirmButton = {
                TextButton(onClick = {
                    confirmDelete = false
                    planner.write(onDone = { planner.divesChanged(); onBack() }) { planner.store.delete("dives", diveId) }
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
