package com.divingos.mobile.data

import android.content.ContentValues
import java.time.LocalDate

/** Same lists as the website's TripService / TripGearService, so trips sync cleanly later. */
object TripOptions {
    val STATUSES = listOf("Planning", "Confirmed", "Completed", "Cancelled")

    val COST_CATEGORIES = listOf(
        "Flights", "Accommodation", "Diving", "Equipment Rental", "Transport", "Food",
        "Travel Insurance", "DAN Coverage", "Passport/Visa", "Emergency Fund", "Spending Money", "Other",
    )

    val GEAR_STATUSES = listOf("owned", "rent", "purchase")
    val GEAR_STATUS_LABELS = mapOf("owned" to "Own", "rent" to "Rent", "purchase" to "Buy before trip")

    val DEFAULT_PLANNING_ITEMS: Map<String, List<String>> = linkedMapOf(
        "Destination & Goals" to listOf(
            "Pick a destination",
            "Write your primary quest (the one thing that makes this trip a success)",
            "Set main objectives and optional side-quest goals",
            "Review your dive history at this destination",
        ),
        "Research" to listOf(
            "Accommodation options (resort / self-catering / hotel)",
            "Food options",
            "Flights",
            "Vehicle / gear rental",
            "Dive sites — marine life & conditions",
            "Gear requirements",
            "Certification requirements",
        ),
        "Budget & Savings" to listOf("Set a budget per category", "Set up a savings plan", "Track spending"),
        "Booking Phase" to listOf(
            "Book flights", "Book accommodation", "Book dive package / trips", "Purchase travel insurance", "Register with DAN",
        ),
        "Preparation Phase" to listOf(
            "Arrange training / refresher dives if needed",
            "Service gear / arrange rentals",
            "Confirm passport & visa",
            "Notify bank of travel",
            "Arrange pet / house / plant care",
        ),
        "Final Countdown" to listOf(
            "30 days out: confirm all bookings",
            "30 days out: check and pack gear",
            "7 days out: check weather forecast",
            "7 days out: confirm airport transfers",
            "Day before: charge devices, print/save documents",
        ),
        "Travel & Safety Admin" to listOf("Passport and visa", "Travel insurance", "DAN notification / membership", "Emergency contacts"),
    )
    val PLANNING_SECTIONS: List<String> get() = DEFAULT_PLANNING_ITEMS.keys.toList()
}

data class Trip(
    val id: Long = 0,
    val name: String = "",
    val destination: String? = null,
    val country: String? = null,
    val region: String? = null,
    val startDate: LocalDate? = null,
    val endDate: LocalDate? = null,
    val status: String = "Planning",
    val diveOperator: String? = null,
    val accommodation: String? = null,
    val transport: String? = null,
    val contacts: String? = null,
    val primaryQuest: String? = null,
    val notes: String? = null,
    val currentSavings: Double? = null,
    // Filled by list queries.
    val checklistDone: Int = 0,
    val checklistTotal: Int = 0,
) {
    val place: String get() = listOfNotNull(destination, country).joinToString(", ")
}

data class ChecklistItem(val id: Long, val section: String, val text: String, val done: Boolean)
data class PackingItem(val id: Long, val name: String, val packed: Boolean)
data class TripGear(val id: Long, val name: String, val status: String, val equipmentId: Long?)
data class TripCost(val id: Long, val category: String, val description: String?, val amount: Double, val date: LocalDate?)
data class CandidateSite(
    val id: Long = 0,
    val name: String = "",
    val location: String? = null,
    val maxDepthM: Double? = null,
    val difficulty: String? = null,
    val minCertification: String? = null,
    val species: String? = null,
    val notes: String? = null,
    val selected: Boolean = false,
)

data class BudgetRow(val category: String, val planned: Double, val actual: Double)

class TripRepository(private val helper: DiveDatabase) {
    private val db get() = helper.writableDatabase

    fun list(): List<Trip> = helper.readableDatabase.rawQuery(
        """
        SELECT t.*,
            (SELECT COUNT(*) FROM trip_planning_items p WHERE p.trip_id = t.id AND p.is_done = 1) AS done_count,
            (SELECT COUNT(*) FROM trip_planning_items p WHERE p.trip_id = t.id) AS total_count
        FROM trips t
        ORDER BY CASE WHEN t.status IN ('Completed', 'Cancelled') THEN 1 ELSE 0 END,
                 COALESCE(t.start_date, '9999') ASC, t.id DESC
        """.trimIndent(),
        null,
    ).use { c ->
        generateSequence {
            if (!c.moveToNext()) null else Trip(
                id = c.long("id"),
                name = c.str("name").orEmpty(),
                destination = c.str("destination"),
                country = c.str("country"),
                region = c.str("region"),
                startDate = c.date("start_date"),
                endDate = c.date("end_date"),
                status = c.str("status") ?: "Planning",
                diveOperator = c.str("dive_operator"),
                accommodation = c.str("accommodation"),
                transport = c.str("transport"),
                contacts = c.str("contacts"),
                primaryQuest = c.str("primary_quest"),
                notes = c.str("notes"),
                currentSavings = c.dbl("current_savings"),
                checklistDone = c.int("done_count") ?: 0,
                checklistTotal = c.int("total_count") ?: 0,
            )
        }.toList()
    }

    fun get(id: Long): Trip? = list().firstOrNull { it.id == id }

    /** New trips get the website's default planning checklist. */
    fun save(trip: Trip): Long {
        require(trip.name.isNotBlank()) { "Trip name is required." }
        if (trip.startDate != null && trip.endDate != null) {
            require(!trip.endDate.isBefore(trip.startDate)) { "The end date must be on or after the start date." }
        }
        val values = ContentValues().apply {
            put("name", trip.name.trim())
            put("destination", trip.destination.clean())
            put("country", trip.country.clean())
            put("region", trip.region.clean())
            put("start_date", trip.startDate?.toString())
            put("end_date", trip.endDate?.toString())
            put("status", trip.status)
            put("dive_operator", trip.diveOperator.clean())
            put("accommodation", trip.accommodation.clean())
            put("transport", trip.transport.clean())
            put("contacts", trip.contacts.clean())
            put("primary_quest", trip.primaryQuest.clean())
            put("notes", trip.notes.clean())
            put("current_savings", trip.currentSavings)
            put("updated_at", System.currentTimeMillis())
        }
        if (trip.id != 0L) {
            db.update("trips", values, "id = ?", arrayOf(trip.id.toString()))
            return trip.id
        }
        values.put("created_at", System.currentTimeMillis())
        val database = db
        database.beginTransaction()
        try {
            val id = database.insertOrThrow("trips", null, values)
            var order = 0
            TripOptions.DEFAULT_PLANNING_ITEMS.forEach { (section, items) ->
                items.forEach { text ->
                    database.insertOrThrow("trip_planning_items", null, ContentValues().apply {
                        put("trip_id", id); put("section", section); put("item_text", text); put("sort_order", order++)
                    })
                }
            }
            database.setTransactionSuccessful()
            return id
        } finally {
            database.endTransaction()
        }
    }

    fun delete(id: Long) {
        db.delete("trips", "id = ?", arrayOf(id.toString()))
    }

    // ---- Checklist ----

    fun checklist(tripId: Long): List<ChecklistItem> = helper.readableDatabase.rawQuery(
        "SELECT * FROM trip_planning_items WHERE trip_id = ? ORDER BY sort_order, id", arrayOf(tripId.toString()),
    ).use { c -> generateSequence { if (c.moveToNext()) ChecklistItem(c.long("id"), c.str("section").orEmpty(), c.str("item_text").orEmpty(), c.bool("is_done")) else null }.toList() }

    fun setChecklistDone(id: Long, done: Boolean) {
        db.update("trip_planning_items", ContentValues().apply { put("is_done", if (done) 1 else 0) }, "id = ?", arrayOf(id.toString()))
    }

    fun addChecklistItem(tripId: Long, section: String, text: String) {
        val clean = text.clean() ?: return
        val next = db.rawQuery("SELECT COALESCE(MAX(sort_order), -1) + 1 FROM trip_planning_items WHERE trip_id = ?", arrayOf(tripId.toString()))
            .use { if (it.moveToFirst()) it.getInt(0) else 0 }
        db.insertOrThrow("trip_planning_items", null, ContentValues().apply {
            put("trip_id", tripId); put("section", section); put("item_text", clean); put("sort_order", next)
        })
    }

    fun deleteChecklistItem(id: Long) {
        db.delete("trip_planning_items", "id = ?", arrayOf(id.toString()))
    }

    // ---- Packing ----

    fun packing(tripId: Long): List<PackingItem> = helper.readableDatabase.rawQuery(
        "SELECT * FROM trip_packing_items WHERE trip_id = ? ORDER BY is_packed, id", arrayOf(tripId.toString()),
    ).use { c -> generateSequence { if (c.moveToNext()) PackingItem(c.long("id"), c.str("item_name").orEmpty(), c.bool("is_packed")) else null }.toList() }

    fun addPacking(tripId: Long, name: String) {
        val clean = name.clean() ?: return
        db.insertOrThrow("trip_packing_items", null, ContentValues().apply { put("trip_id", tripId); put("item_name", clean) })
    }

    fun setPacked(id: Long, packed: Boolean) {
        db.update("trip_packing_items", ContentValues().apply { put("is_packed", if (packed) 1 else 0) }, "id = ?", arrayOf(id.toString()))
    }

    fun deletePacking(id: Long) {
        db.delete("trip_packing_items", "id = ?", arrayOf(id.toString()))
    }

    // ---- Gear ----

    fun gear(tripId: Long): List<TripGear> = helper.readableDatabase.rawQuery(
        "SELECT * FROM trip_gear_items WHERE trip_id = ? ORDER BY CASE status WHEN 'owned' THEN 0 WHEN 'rent' THEN 1 ELSE 2 END, id",
        arrayOf(tripId.toString()),
    ).use { c ->
        generateSequence {
            if (c.moveToNext()) TripGear(c.long("id"), c.str("item_name").orEmpty(), c.str("status") ?: "owned", c.int("linked_equipment_id")?.toLong()) else null
        }.toList()
    }

    /** A link to the equipment inventory only makes sense for gear you own (as on the website). */
    fun addGear(tripId: Long, name: String, status: String, equipmentId: Long?) {
        val clean = name.clean() ?: return
        db.insertOrThrow("trip_gear_items", null, ContentValues().apply {
            put("trip_id", tripId)
            put("item_name", clean)
            put("status", status.takeIf { it in TripOptions.GEAR_STATUSES } ?: "owned")
            put("linked_equipment_id", if (status == "owned") equipmentId else null)
        })
    }

    fun setGearStatus(id: Long, status: String) {
        db.update("trip_gear_items", ContentValues().apply {
            put("status", status)
            if (status != "owned") putNull("linked_equipment_id")
        }, "id = ?", arrayOf(id.toString()))
    }

    fun deleteGear(id: Long) {
        db.delete("trip_gear_items", "id = ?", arrayOf(id.toString()))
    }

    // ---- Budget ----

    fun budget(tripId: Long): List<BudgetRow> {
        val planned = helper.readableDatabase.rawQuery(
            "SELECT category, planned_amount FROM trip_budget_categories WHERE trip_id = ?", arrayOf(tripId.toString()),
        ).use { c -> generateSequence { if (c.moveToNext()) c.getString(0) to c.getDouble(1) else null }.toMap() }
        val actual = helper.readableDatabase.rawQuery(
            "SELECT category, SUM(amount) FROM trip_costs WHERE trip_id = ? GROUP BY category", arrayOf(tripId.toString()),
        ).use { c -> generateSequence { if (c.moveToNext()) c.getString(0) to c.getDouble(1) else null }.toMap() }
        return TripOptions.COST_CATEGORIES.map { BudgetRow(it, planned[it] ?: 0.0, actual[it] ?: 0.0) }
    }

    fun setPlanned(tripId: Long, category: String, amount: Double?) {
        if (amount == null || amount <= 0.0) {
            db.delete("trip_budget_categories", "trip_id = ? AND category = ?", arrayOf(tripId.toString(), category))
        } else {
            db.insertWithOnConflict("trip_budget_categories", null, ContentValues().apply {
                put("trip_id", tripId); put("category", category); put("planned_amount", amount)
            }, android.database.sqlite.SQLiteDatabase.CONFLICT_REPLACE)
        }
    }

    fun costs(tripId: Long): List<TripCost> = helper.readableDatabase.rawQuery(
        "SELECT * FROM trip_costs WHERE trip_id = ? ORDER BY COALESCE(cost_date, '') DESC, id DESC", arrayOf(tripId.toString()),
    ).use { c ->
        generateSequence {
            if (c.moveToNext()) TripCost(c.long("id"), c.str("category").orEmpty(), c.str("description"), c.dbl("amount") ?: 0.0, c.date("cost_date")) else null
        }.toList()
    }

    fun addCost(tripId: Long, category: String, description: String?, amount: Double, date: LocalDate?) {
        require(amount > 0) { "Enter an amount above zero." }
        db.insertOrThrow("trip_costs", null, ContentValues().apply {
            put("trip_id", tripId); put("category", category); put("description", description.clean())
            put("amount", amount); put("cost_date", date?.toString())
        })
    }

    fun deleteCost(id: Long) {
        db.delete("trip_costs", "id = ?", arrayOf(id.toString()))
    }

    // ---- Candidate dive sites ----

    fun sites(tripId: Long): List<CandidateSite> = helper.readableDatabase.rawQuery(
        "SELECT * FROM trip_candidate_sites WHERE trip_id = ? ORDER BY is_selected DESC, id", arrayOf(tripId.toString()),
    ).use { c ->
        generateSequence {
            if (!c.moveToNext()) null else CandidateSite(
                id = c.long("id"),
                name = c.str("name").orEmpty(),
                location = c.str("location_text"),
                maxDepthM = c.dbl("max_depth_m"),
                difficulty = c.str("difficulty_level"),
                minCertification = c.str("min_certification"),
                species = c.str("signature_species"),
                notes = c.str("notes"),
                selected = c.bool("is_selected"),
            )
        }.toList()
    }

    fun saveSite(tripId: Long, site: CandidateSite) {
        val values = ContentValues().apply {
            put("trip_id", tripId)
            put("name", site.name.trim())
            put("location_text", site.location.clean())
            put("max_depth_m", site.maxDepthM)
            put("difficulty_level", site.difficulty.clean())
            put("min_certification", site.minCertification.clean())
            put("signature_species", site.species.clean())
            put("notes", site.notes.clean())
            put("is_selected", if (site.selected) 1 else 0)
        }
        if (site.id == 0L) db.insertOrThrow("trip_candidate_sites", null, values)
        else db.update("trip_candidate_sites", values, "id = ?", arrayOf(site.id.toString()))
    }

    /** Unlike the website (one pick), several sites can be on the plan — a trip usually dives more than one. */
    fun setSiteSelected(id: Long, selected: Boolean) {
        db.update("trip_candidate_sites", ContentValues().apply { put("is_selected", if (selected) 1 else 0) }, "id = ?", arrayOf(id.toString()))
    }

    fun deleteSite(id: Long) {
        db.delete("trip_candidate_sites", "id = ?", arrayOf(id.toString()))
    }
}
