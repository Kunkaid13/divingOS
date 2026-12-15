package com.divingos.mobile.ui

import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Button
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.AppUpdate
import com.divingos.mobile.data.WebsiteImport
import kotlinx.coroutines.CancellationException
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/** Choose the website's file → see what would change → import. */
@Composable
fun WebsiteImportScreen(vm: PlannerViewModel, onBack: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var text by remember { mutableStateOf<String?>(null) }
    var websiteWins by remember { mutableStateOf(false) }
    var preview by remember { mutableStateOf<WebsiteImport.Result?>(null) }
    var clashes by remember { mutableStateOf<List<String>>(emptyList()) }
    var done by remember { mutableStateOf<WebsiteImport.Result?>(null) }
    var error by remember { mutableStateOf<String?>(null) }
    var busy by remember { mutableStateOf(false) }

    fun attempt(block: suspend () -> Unit) = scope.launch {
        busy = true
        error = null
        val failure = runCatching { block() }.exceptionOrNull()
        busy = false
        if (failure != null && failure !is CancellationException) error = failure.message ?: "Something went wrong."
    }
    suspend fun review(contents: String) {
        val result = withContext(Dispatchers.IO) { WebsiteImport(vm.database).preview(contents, websiteWins) }
        if (!websiteWins) clashes = result.conflicts
        preview = result
        text = contents
    }
    val open = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        if (uri != null) {
            done = null
            preview = null
            text = null
            websiteWins = false
            attempt {
                review(withContext(Dispatchers.IO) { context.contentResolver.openInputStream(uri)?.bufferedReader()?.use { it.readText() } ?: error("The file could not be opened.") })
            }
        }
    }
    val choose = { open.launch(arrayOf("application/json", "text/*", "application/octet-stream")) }

    BackScaffold("Import from the website", onBack) {
        val shown = preview
        val finished = done
        if (finished != null) {
            Counts(finished)
            Text(if (finished.conflicts.isEmpty()) "Done. The phone now has everything in that file." else "Done. Where both had changed, the phone's values were kept.", color = MaterialTheme.colorScheme.tertiary, fontWeight = FontWeight.SemiBold)
            Button(onClick = onBack, modifier = Modifier.fillMaxWidth()) { Text("Close") }
            return@BackScaffold
        }
        if (shown == null) {
            SectionCard("First, on the website") {
                Text("1. Sign in and open Dive → Phone app.")
                Text("2. Tap Download the file for the phone.")
                Text("3. Come back here and choose that file.")
            }
            Button(onClick = choose, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text("Choose the file") }
            SectionCard("Good to know") {
                Muted("You'll see what changes before anything is saved. Records you already have are updated, not added twice, and nothing is deleted. Photos and friends stay on the website.")
            }
        } else {
            if (shown.older) Text("You already imported a newer file from the website, so records from that one are left as they are.", color = MaterialTheme.colorScheme.secondary)
            if (shown.changes == 0) {
                Text("Everything in this file is already on the phone.", color = MaterialTheme.colorScheme.tertiary)
            } else {
                Text("This is what would change. Nothing has been saved yet.", fontWeight = FontWeight.SemiBold)
            }
            Counts(shown)
            if (clashes.isNotEmpty()) {
                SectionCard("Different in both places") {
                    clashes.take(8).forEach { Text(it, style = MaterialTheme.typography.bodySmall) }
                    if (clashes.size > 8) Muted("and ${clashes.size - 8} more")
                    Row(
                        Modifier.fillMaxWidth().clickable(enabled = !busy) { websiteWins = !websiteWins; text?.let { attempt { review(it) } } }.padding(vertical = 8.dp),
                        verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp),
                    ) {
                        Checkbox(checked = websiteWins, onCheckedChange = null)
                        Text("Use the website's values for these. Otherwise the phone's are kept.")
                    }
                }
            }
            Button(
                onClick = {
                    attempt {
                        done = withContext(Dispatchers.IO) { WebsiteImport(vm.database).import(text!!, websiteWins) }
                        vm.refresh()
                        vm.divesChanged()
                    }
                },
                enabled = !busy, modifier = Modifier.fillMaxWidth(),
            ) { Text("Import") }
            OutlinedButton(onClick = choose, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text("Choose another file") }
        }
        if (busy) CircularProgressIndicator()
        error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
    }
}

@Composable
private fun Counts(result: WebsiteImport.Result) = SectionCard("In this file") {
    result.sections.forEach { s ->
        val parts = listOf(s.added to "new", s.updated to "updated", s.unchanged to "already here", s.details to "linked details", s.skipped to "left out").filter { it.first > 0 }
        Text(s.label, fontWeight = FontWeight.SemiBold)
        Muted(parts.joinToString(" · ") { "${it.first} ${it.second}" })
        if (s.names.isNotEmpty()) Muted(s.names.joinToString(", ") + if (s.added > s.names.size) " …" else "")
    }
}

/** Shown on every main page while a newer version is waiting. */
@Composable
fun UpdateNotice(onOpen: () -> Unit) {
    val release by AppUpdate.available.collectAsState()
    release?.let {
        Surface(color = MaterialTheme.colorScheme.primaryContainer, contentColor = MaterialTheme.colorScheme.onPrimaryContainer, modifier = Modifier.fillMaxWidth().clickable(onClick = onOpen)) {
            Row(Modifier.padding(horizontal = 16.dp, vertical = 12.dp)) {
                Text("Version ${it.versionName} of the app is ready", Modifier.weight(1f))
                Text("Update", fontWeight = FontWeight.SemiBold)
            }
        }
    }
}

@Composable
fun UpdateScreen(onBack: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val release by AppUpdate.available.collectAsState()
    var message by remember { mutableStateOf<String?>(null) }
    var failed by remember { mutableStateOf(false) }
    var checking by remember { mutableStateOf(false) }
    var downloading by remember { mutableStateOf(false) }
    var progress by remember { mutableFloatStateOf(0f) }
    var file by remember { mutableStateOf<File?>(null) }

    fun attempt(block: suspend () -> Unit) = scope.launch {
        message = null
        failed = false
        val failure = runCatching { block() }.exceptionOrNull()
        checking = false
        downloading = false
        if (failure != null && failure !is CancellationException) {
            failed = true
            message = failure.message ?: "Something went wrong."
        }
    }
    fun check() = attempt {
        checking = true
        file = null
        if (AppUpdate.check(context) == null) message = "You have the newest version."
    }
    LaunchedEffect(Unit) { check() }

    BackScaffold("App updates", onBack) {
        LabelValue("Installed", AppUpdate.installedName(context))
        val r = release
        if (r != null) {
            SectionCard("Version ${r.versionName}") {
                if (r.notes.isNotBlank()) Text(r.notes)
                Muted("%.1f MB".format(r.size / 1_000_000.0))
            }
            val ready = file
            if (ready == null) {
                Button(onClick = {
                    attempt {
                        downloading = true
                        progress = 0f
                        val apk = AppUpdate.download(context, r) { progress = it }
                        file = apk
                        AppUpdate.install(context, apk)
                    }
                }, enabled = !downloading && !checking, modifier = Modifier.fillMaxWidth()) { Text(if (downloading) "Downloading…" else "Download and install") }
            } else {
                Button(onClick = { attempt { AppUpdate.install(context, ready) } }, modifier = Modifier.fillMaxWidth()) { Text("Install") }
            }
            if (downloading) LinearProgressIndicator(progress = { progress }, modifier = Modifier.fillMaxWidth())
            Muted("Your dives and everything else stay as they are. The first time, Android asks you to allow divingOS to install apps: switch it on, then tap Install again if the update does not carry on by itself.")
        }
        message?.let { Text(it, color = if (failed) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.tertiary) }
        OutlinedButton(onClick = { check() }, enabled = !checking && !downloading, modifier = Modifier.fillMaxWidth()) { Text(if (checking) "Checking…" else "Check again") }
        Muted("The app looks for a new version on GitHub once a day when you open it.")
    }
}
