package com.divingos.mobile.ui

import android.app.Application
import android.content.Context
import android.net.Uri
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.divingos.mobile.data.Dive
import com.divingos.mobile.data.DiveDatabase
import com.divingos.mobile.dc.ComputerDescriptor
import com.divingos.mobile.dc.DiveImporter
import com.divingos.mobile.dc.ImportState
import com.divingos.mobile.dc.NativeDiveComputer
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

class AppViewModel(app: Application) : AndroidViewModel(app) {
    private val db = DiveDatabase.get(app)
    private val prefs = app.getSharedPreferences("divingos", Context.MODE_PRIVATE)
    val importer = DiveImporter(app, db)

    private val _dives = MutableStateFlow<List<Dive>>(emptyList())
    val dives: StateFlow<List<Dive>> = _dives

    val computers: List<ComputerDescriptor> by lazy { NativeDiveComputer.serialComputers }

    private val _computer = MutableStateFlow(defaultComputer())
    val computer: StateFlow<ComputerDescriptor> = _computer

    val importState: StateFlow<ImportState> = importer.state

    init {
        refresh()
    }

    fun refresh() {
        viewModelScope.launch { _dives.value = withContext(Dispatchers.IO) { db.listDives() } }
    }

    suspend fun loadDive(id: Long): Dive? = withContext(Dispatchers.IO) { db.getDive(id) }

    fun saveDetails(id: Long, site: String, notes: String) {
        viewModelScope.launch {
            withContext(Dispatchers.IO) { db.updateDetails(id, site, notes) }
            refresh()
        }
    }

    fun deleteDive(id: Long) {
        viewModelScope.launch {
            withContext(Dispatchers.IO) { db.deleteDive(id) }
            refresh()
        }
    }

    fun selectComputer(value: ComputerDescriptor) {
        _computer.value = value
        prefs.edit().putString("computer_vendor", value.vendor).putString("computer_product", value.product).apply()
    }

    fun adapterCount(): Int = importer.findAdapters().size

    fun startDownload(onlyNew: Boolean, verbose: Boolean) {
        viewModelScope.launch {
            importer.download(_computer.value, onlyNew, verbose)
            refresh()
        }
    }

    fun importDump(uri: Uri) {
        viewModelScope.launch {
            val bytes = withContext(Dispatchers.IO) {
                getApplication<Application>().contentResolver.openInputStream(uri)?.use { it.readBytes() }
            }
            if (bytes != null) importer.importDump(_computer.value, bytes)
            refresh()
        }
    }

    fun cancelDownload() = importer.cancel()
    fun resetImport() = importer.reset()

    private fun defaultComputer(): ComputerDescriptor {
        val vendor = prefs.getString("computer_vendor", "Scubapro") ?: "Scubapro"
        val product = prefs.getString("computer_product", "Mantis") ?: "Mantis"
        return computers.firstOrNull { it.vendor == vendor && it.product == product }
            ?: computers.firstOrNull { it.vendor == "Scubapro" && it.product == "Mantis" }
            ?: computers.first()
    }
}
