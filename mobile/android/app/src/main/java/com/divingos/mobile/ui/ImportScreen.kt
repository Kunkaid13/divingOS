package com.divingos.mobile.ui

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.Usb
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.divingos.mobile.dc.ComputerDescriptor
import com.divingos.mobile.dc.ImportState
import kotlinx.coroutines.delay
import androidx.compose.runtime.LaunchedEffect

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ImportScreen(vm: AppViewModel, onBack: () -> Unit, onFinished: () -> Unit) {
    val state by vm.importState.collectAsState()
    val computer by vm.computer.collectAsState()
    var onlyNew by remember { mutableStateOf(true) }
    var verbose by remember { mutableStateOf(false) }
    var pickComputer by remember { mutableStateOf(false) }
    var adapters by remember { mutableIntStateOf(vm.adapterCount()) }
    val busy = state is ImportState.Downloading || state is ImportState.Connecting || state is ImportState.WaitingForPermission

    // Re-check for a plugged-in cradle every couple of seconds while idle.
    LaunchedEffect(busy) {
        while (!busy) {
            adapters = vm.adapterCount()
            delay(2000)
        }
    }
    DisposableEffect(Unit) { onDispose { vm.resetImport() } }

    val dumpPicker = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        if (uri != null) vm.importDump(uri)
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text("Import from dive computer") },
                navigationIcon = { IconButton(onClick = onBack, enabled = !busy) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
            )
        },
    ) { padding ->
        Column(
            Modifier.padding(padding).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Text("Dive computer", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(computer.label, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
                        TextButton(onClick = { pickComputer = true }, enabled = !busy) { Text("Change") }
                    }
                    HorizontalDivider()
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Icon(Icons.Outlined.Usb, null, tint = if (adapters > 0) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant)
                        Spacer(Modifier.width(10.dp))
                        Text(
                            if (adapters > 0) "Cradle connected" else "Plug the cradle into this phone with a USB-OTG adapter",
                            color = if (adapters > 0) MaterialTheme.colorScheme.onSurface else MaterialTheme.colorScheme.onSurfaceVariant,
                        )
                    }
                    ToggleRow("Only dives since the last import", onlyNew, !busy) { onlyNew = it }
                    ToggleRow("Detailed technical log", verbose, !busy) { verbose = it }
                }
            }

            when (val s = state) {
                ImportState.Idle -> Button(
                    onClick = { vm.startDownload(onlyNew, verbose) },
                    enabled = adapters > 0,
                    modifier = Modifier.fillMaxWidth(),
                ) { Text("Download dives") }

                ImportState.WaitingForPermission -> StatusCard("Allow USB access", "Tap Allow on the Android prompt so divingOS can talk to the cradle.")

                ImportState.Connecting -> Progress("Connecting to the ${computer.product}…", null, null) { vm.cancelDownload() }

                is ImportState.Downloading -> Progress(
                    "Downloading from the ${computer.product}…",
                    s.fraction,
                    if (s.received > 0) "${s.received} dives read" else "Keep the computer in the cradle",
                ) { vm.cancelDownload() }

                is ImportState.Done -> {
                    ResultCard(
                        ok = true,
                        title = if (s.newDives == 0) "Your logbook is up to date" else "Imported ${s.newDives} new ${if (s.newDives == 1) "dive" else "dives"}",
                        body = buildString {
                            append(s.computer)
                            s.serial?.let { append(" · serial $it") }
                            s.firmware?.let { append(" · firmware $it") }
                            if (s.alreadyLogged > 0) append("\n${s.alreadyLogged} were already in your logbook.")
                            if (s.failed > 0) append("\n${s.failed} could not be fully read and were saved with partial data.")
                        },
                    )
                    Button(onClick = onFinished, modifier = Modifier.fillMaxWidth()) { Text("View logbook") }
                }

                is ImportState.Failed -> {
                    ResultCard(ok = false, title = "Import failed", body = s.message)
                    if (s.log.isNotBlank()) TechnicalLog(s.log)
                    Button(onClick = { vm.resetImport() }, modifier = Modifier.fillMaxWidth()) { Text("Try again") }
                }
            }

            Spacer(Modifier.padding(4.dp))
            Text("Tips", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
            Text(
                "• Seat the computer firmly in the cradle; its infrared window must line up with the cradle's.\n" +
                    "• Wipe both windows clean and dry.\n" +
                    "• Leave it in place until the download finishes.",
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
            )
            OutlinedButton(onClick = { dumpPicker.launch(arrayOf("*/*")) }, enabled = !busy, modifier = Modifier.fillMaxWidth()) {
                Text("Import a memory dump file (testing)")
            }
        }
    }

    if (pickComputer) {
        ComputerPicker(vm.computers, onDismiss = { pickComputer = false }) {
            vm.selectComputer(it)
            pickComputer = false
        }
    }
}

@Composable
private fun ToggleRow(label: String, checked: Boolean, enabled: Boolean, onChange: (Boolean) -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Text(label, Modifier.weight(1f))
        Switch(checked = checked, onCheckedChange = onChange, enabled = enabled)
    }
}

@Composable
private fun Progress(title: String, fraction: Float?, detail: String?, onCancel: () -> Unit) {
    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
        Column(Modifier.padding(14.dp).fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(title, fontWeight = FontWeight.SemiBold)
            if (fraction != null) {
                LinearProgressIndicator(progress = { fraction }, modifier = Modifier.fillMaxWidth())
            } else {
                LinearProgressIndicator(modifier = Modifier.fillMaxWidth())
            }
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(
                    listOfNotNull(fraction?.let { "${(it * 100).toInt()}%" }, detail).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    modifier = Modifier.weight(1f),
                )
                TextButton(onClick = onCancel) { Text("Cancel") }
            }
        }
    }
}

@Composable
private fun StatusCard(title: String, body: String) {
    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
        Column(Modifier.padding(14.dp)) {
            Text(title, fontWeight = FontWeight.SemiBold)
            Text(body, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun ResultCard(ok: Boolean, title: String, body: String) {
    Card(
        colors = CardDefaults.cardColors(
            containerColor = if (ok) MaterialTheme.colorScheme.primaryContainer else MaterialTheme.colorScheme.errorContainer,
        ),
    ) {
        Row(Modifier.padding(14.dp)) {
            Icon(
                if (ok) Icons.Outlined.CheckCircle else Icons.Outlined.ErrorOutline,
                null,
                tint = if (ok) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.error,
            )
            Spacer(Modifier.width(10.dp))
            Column {
                Text(title, fontWeight = FontWeight.SemiBold)
                Text(body, style = MaterialTheme.typography.bodySmall)
            }
        }
    }
}

@Composable
private fun TechnicalLog(log: String) {
    var open by remember { mutableStateOf(false) }
    val context = LocalContext.current
    Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
        Column(Modifier.padding(14.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text("Technical log", fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f).clickable { open = !open })
                TextButton(onClick = {
                    val clipboard = context.getSystemService(Context.CLIPBOARD_SERVICE) as ClipboardManager
                    clipboard.setPrimaryClip(ClipData.newPlainText("divingOS import log", log))
                }) { Text("Copy") }
                TextButton(onClick = { open = !open }) { Text(if (open) "Hide" else "Show") }
            }
            if (open) {
                Text(log, fontFamily = FontFamily.Monospace, fontSize = 11.sp, modifier = Modifier.heightIn(max = 320.dp).verticalScroll(rememberScrollState()))
            }
        }
    }
}

@Composable
private fun ComputerPicker(all: List<ComputerDescriptor>, onDismiss: () -> Unit, onPick: (ComputerDescriptor) -> Unit) {
    var query by remember { mutableStateOf("") }
    val filtered = remember(query) {
        val q = query.trim().lowercase()
        if (q.isEmpty()) all else all.filter { it.label.lowercase().contains(q) }
    }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Choose your dive computer") },
        text = {
            Column {
                OutlinedTextField(query, { query = it }, placeholder = { Text("Search, e.g. Mantis") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Spacer(Modifier.padding(4.dp))
                LazyColumn(Modifier.heightIn(max = 380.dp)) {
                    items(filtered, key = { it.label }) { c ->
                        Text(c.label, Modifier.fillMaxWidth().clickable { onPick(c) }.padding(vertical = 10.dp))
                    }
                }
            }
        },
        confirmButton = { TextButton(onClick = onDismiss) { Text("Close") } },
    )
}
