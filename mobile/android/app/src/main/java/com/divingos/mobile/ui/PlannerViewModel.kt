package com.divingos.mobile.ui

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.divingos.mobile.data.BudgetRow
import com.divingos.mobile.data.ChecklistItem
import com.divingos.mobile.data.Dive
import com.divingos.mobile.data.DiveDatabase
import com.divingos.mobile.data.EquipmentItem
import com.divingos.mobile.data.EquipmentRepository
import com.divingos.mobile.data.PackingItem
import com.divingos.mobile.data.Record
import com.divingos.mobile.data.RecordStore
import com.divingos.mobile.data.ServiceRecord
import com.divingos.mobile.data.Trip
import com.divingos.mobile.data.TripCost
import com.divingos.mobile.data.TripGear
import com.divingos.mobile.data.TripRepository
import com.divingos.mobile.data.WebsiteExport
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

data class TripDetail(
    val trip: Trip,
    val checklist: List<ChecklistItem>,
    val packing: List<PackingItem>,
    val gear: List<TripGear>,
    val budget: List<BudgetRow>,
    val costs: List<TripCost>,
    val sites: List<Record>,
    val dives: List<Dive>,
    /** The trip row with every planning field. */
    val record: Record,
    val destinations: List<Record>,
    val accommodation: List<Record>,
)

/** Everything except the dive computer. Screens reload their detail whenever [version] changes after a write. */
class PlannerViewModel(app: Application) : AndroidViewModel(app) {
    private val db = DiveDatabase.get(app)
    val database: DiveDatabase get() = db
    val equipmentRepo = EquipmentRepository(db)
    val tripRepo = TripRepository(db)
    val store = RecordStore(db)

    /** Set by the activity: the logbook list is kept by [AppViewModel]. */
    var onDivesChanged: () -> Unit = {}

    /** Call after adding, editing or renaming anything the logbook list shows. */
    fun divesChanged() {
        viewModelScope.launch {
            withContext(Dispatchers.IO) { db.renumber() }
            onDivesChanged()
        }
    }

    fun dive(id: Long): Dive? = db.getDive(id)
    fun allDives(): List<Dive> = db.listDives()

    fun websiteExport(): WebsiteExport.Result {
        val app = getApplication<Application>()
        return WebsiteExport(db).build(app.packageManager.getPackageInfo(app.packageName, 0).versionName.orEmpty())
    }

    private val _equipment = MutableStateFlow<List<EquipmentItem>>(emptyList())
    val equipment: StateFlow<List<EquipmentItem>> = _equipment

    private val _trips = MutableStateFlow<List<Trip>>(emptyList())
    val trips: StateFlow<List<Trip>> = _trips

    private val _version = MutableStateFlow(0)
    val version: StateFlow<Int> = _version

    val currency: String = app.getSharedPreferences("divingos", 0).getString("currency", "ZAR") ?: "ZAR"

    init {
        refresh()
    }

    fun refresh() {
        viewModelScope.launch {
            withContext(Dispatchers.IO) {
                _equipment.value = equipmentRepo.list()
                _trips.value = tripRepo.list()
            }
            _version.value++
        }
    }

    /** Runs a write off the main thread, then refreshes lists and open details. Errors go to [onError]. */
    fun write(onError: (String) -> Unit = {}, onDone: () -> Unit = {}, block: suspend () -> Unit) {
        viewModelScope.launch {
            val error = withContext(Dispatchers.IO) { runCatching { block() }.exceptionOrNull() }
            if (error != null) {
                onError(error.message ?: "Something went wrong.")
            } else {
                refresh()
                onDone()
            }
        }
    }

    suspend fun equipmentItem(id: Long): EquipmentItem? = withContext(Dispatchers.IO) { equipmentRepo.get(id) }
    suspend fun services(id: Long): List<ServiceRecord> = withContext(Dispatchers.IO) { equipmentRepo.services(id) }
    suspend fun trip(id: Long): Trip? = withContext(Dispatchers.IO) { tripRepo.get(id) }

    suspend fun tripDetail(id: Long): TripDetail? = withContext(Dispatchers.IO) {
        val trip = tripRepo.get(id) ?: return@withContext null
        // Dives on the trip's dates, unless they were put on another trip, plus any put on this one.
        val inDates = if (trip.startDate != null) db.divesBetween(trip.startDate.toString(), (trip.endDate ?: trip.startDate).toString()) else emptyList()
        val chosen = db.listDives().filter { it.extra.long("trip_id") == id }
        val dives = (inDates.filter { it.extra.long("trip_id") == null } + chosen).sortedBy { it.startedAt }
        TripDetail(
            trip = trip,
            checklist = tripRepo.checklist(id),
            packing = tripRepo.packing(id),
            gear = tripRepo.gear(id),
            budget = tripRepo.budget(id),
            costs = tripRepo.costs(id),
            sites = store.query("SELECT * FROM trip_candidate_sites WHERE trip_id = ? ORDER BY is_selected DESC, id", id),
            dives = dives,
            record = store.find("trips", id) ?: Record.EMPTY,
            destinations = store.query("SELECT * FROM trip_destination_options WHERE trip_id = ? ORDER BY is_selected DESC, id", id),
            accommodation = store.query("SELECT * FROM trip_accommodation_options WHERE trip_id = ? ORDER BY is_selected DESC, id", id),
        )
    }
}
