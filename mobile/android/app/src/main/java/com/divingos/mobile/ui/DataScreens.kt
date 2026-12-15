package com.divingos.mobile.ui

import android.content.ClipData
import android.content.Context
import android.content.Intent
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.core.content.FileProvider
import com.divingos.mobile.data.CsvImport
import com.divingos.mobile.data.WebsiteExport
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/** Makes one file with everything the website can import. */
@Composable
fun ExportScreen(vm: PlannerViewModel, onBack: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val export = rememberData(vm) { vm.websiteExport() }
    var message by remember { mutableStateOf<String?>(null) }
    var failed by remember { mutableStateOf(false) }

    fun attempt(done: String?, block: suspend () -> Unit) = scope.launch {
        val error = runCatching { block() }.exceptionOrNull()
        failed = error != null
        message = if (error != null) "That didn't work: ${error.message}" else done
    }
    val save = rememberLauncherForActivityResult(ActivityResultContracts.CreateDocument("application/json")) { uri ->
        if (uri != null && export != null) attempt("Saved. Now upload the file on the website.") {
            withContext(Dispatchers.IO) { context.writeText(uri, export.json) }
        }
    }

    BackScaffold("Export for the website", onBack) {
        if (export == null) {
            CircularProgressIndicator()
            return@BackScaffold
        }
        SectionCard("In this file") {
            export.counts.forEach { (label, n) ->
                Row {
                    Text(label, Modifier.weight(1f))
                    Text(n.toString(), fontWeight = FontWeight.SemiBold)
                }
            }
            Muted("Trips include their checklist, gear, packing list, budget and options. Dives include the species, gear and signatures you added. Depth profiles stay on the phone.")
        }
        Button(onClick = { save.launch(WebsiteExport.fileName()) }, modifier = Modifier.fillMaxWidth()) { Text("Save the file") }
        OutlinedButton(onClick = {
            attempt(null) {
                val uri = withContext(Dispatchers.IO) {
                    val dir = File(context.cacheDir, "exports").apply { deleteRecursively(); mkdirs() }
                    val file = File(dir, WebsiteExport.fileName()).apply { writeText(export.json) }
                    FileProvider.getUriForFile(context, "${context.packageName}.files", file)
                }
                val send = Intent(Intent.ACTION_SEND).apply {
                    type = "application/json"
                    putExtra(Intent.EXTRA_STREAM, uri)
                    clipData = ClipData.newRawUri(null, uri)
                    addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                }
                context.startActivity(Intent.createChooser(send, "Share the export"))
            }
        }, modifier = Modifier.fillMaxWidth()) { Text("Share it") }
        message?.let { Text(it, color = if (failed) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.tertiary) }
        SectionCard("Then, on the website") {
            Text("1. Sign in and open Dive → Phone app.")
            Text("2. Choose this file and check the review page.")
            Text("3. Press Import.")
            Muted("Export again whenever you like. The website updates what it already has instead of adding it twice. Things you delete here are not deleted there. To bring the website's changes to the phone, use Import from the website in the menu.")
        }
    }
}

private fun Context.writeText(uri: Uri, text: String) {
    // "wt" empties an existing file first; without it a shorter export would leave old text at the end.
    (contentResolver.openOutputStream(uri, "wt") ?: error("The file could not be opened.")).bufferedWriter().use { it.write(text) }
}

@Composable
fun CsvImportScreen(vm: PlannerViewModel, onBack: () -> Unit) {
    val context = LocalContext.current
    var message by remember { mutableStateOf<String?>(null) }
    var failed by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    val open = rememberLauncherForActivityResult(ActivityResultContracts.OpenDocument()) { uri ->
        if (uri != null) {
            busy = true
            var summary = ""
            vm.write(onError = { busy = false; failed = true; message = it }, onDone = { busy = false; failed = false; message = summary }) {
                val text = context.contentResolver.openInputStream(uri)?.bufferedReader()?.use { it.readText() } ?: error("The file could not be opened.")
                summary = CsvImport(vm.store).import(text).summary
            }
        }
    }
    BackScaffold("Import sites or species", onBack) {
        Text("Choose a CSV file made for the website's Dive Sites or Marine Life import. The app uses the same columns.")
        Button(onClick = { open.launch(arrayOf("text/*", "application/csv", "application/vnd.ms-excel", "application/octet-stream")) }, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text("Choose a file") }
        if (busy) CircularProgressIndicator()
        message?.let { Text(it, color = if (failed) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.tertiary) }
        SectionCard("Good to know") {
            Muted("Sites and species you already have keep their details: only empty fields are filled in. Species named in a site file are linked to that site, and the other way round.")
        }
    }
}
