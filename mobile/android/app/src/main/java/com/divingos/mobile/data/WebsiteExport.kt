package com.divingos.mobile.data

import android.util.Base64
import org.json.JSONArray
import org.json.JSONObject
import java.time.Instant
import java.time.LocalDateTime
import java.time.ZoneId

/**
 * Builds the file the website's "Import from the phone app" page reads
 * (src/Modules/AppImport/AppImportService.php). One array per website table, with the
 * website's column names; links between records are uuids.
 *
 * Dive profiles and the computer's raw data stay on the phone: the website has nowhere to show them.
 */
class WebsiteExport(private val db: DiveDatabase) {
    private val store = RecordStore(db)

    class Result(val json: String, val counts: LinkedHashMap<String, Int>)

    fun build(appVersion: String): Result {
        val tables = tables()
        // Tells the website which of its edits this phone has already taken in (see WebsiteImport).
        store.query("SELECT table_name, uuid, seen_at FROM website_sync").groupBy { it.str("table_name") }.forEach { (table, seen) ->
            val seenAt = seen.associate { it.str("uuid") to it.str("seen_at") }
            tables[table]?.forEach { row -> seenAt[row.getString("uuid")]?.let { row.put("website_seen_at", it) } }
        }
        val counts = LinkedHashMap<String, Int>()
        COUNTED.forEach { (label, names) -> counts[label] = names.sumOf { tables[it]?.size ?: 0 } }
        val data = JSONObject()
        tables.forEach { (table, rows) -> if (rows.isNotEmpty()) data.put(table, JSONArray(rows)) }
        val json = JSONObject()
            .put("format", "divingos-app-export")
            .put("version", 1)
            .put("app_version", appVersion)
            .put("exported_at", LocalDateTime.now().withNano(0).toString())
            .put("data", data)
        return Result(json.toString(), counts)
    }

    /** Every table in the file's form. [wholeCatalogue] includes species you have nothing to do with yet. */
    fun tables(wholeCatalogue: Boolean = false): Map<String, List<JSONObject>> {
        val out = LinkedHashMap<String, List<JSONObject>>()
        fun add(table: String, rows: List<JSONObject>) { out[table] = rows }

        val siteUuid = uuids("dive_sites")
        val speciesUuid = uuids("species")
        val gearUuid = uuids("equipment")
        val tripUuid = uuids("trips")
        val diveUuid = uuids("dives")
        val certUuid = uuids("certifications")
        val inTrip = mapOf("trip_id" to ("trip_uuid" to tripUuid))

        val dives = db.listDives()
        val profiles = { id: Long -> db.getDive(id) }
        val trips = store.query("SELECT id, start_date, COALESCE(end_date, start_date) AS end_date FROM trips WHERE start_date IS NOT NULL AND status <> 'Cancelled' ORDER BY start_date")
        add("dives", dives.map { listed ->
            // Some computers only record temperature and pressure in the profile.
            val needsProfile = listed.waterTempC == null || listed.startPressureBar == null || listed.endPressureBar == null
            diveJson(if (needsProfile) profiles(listed.id) ?: listed else listed, siteUuid, tripUuid, trips)
        })
        add("dive_sites", plain("dive_sites"))
        add("trips", plain("trips"))
        add("species", exportedSpecies(speciesUuid, wholeCatalogue))
        add("species_encounters", plain("species_encounters", mapOf(
            "species_id" to ("species_uuid" to speciesUuid), "dive_id" to ("dive_uuid" to diveUuid), "dive_site_id" to ("dive_site_uuid" to siteUuid))))
        add("bucket_list_items", plain("bucket_list_items", mapOf(
            "linked_dive_site_id" to ("dive_site_uuid" to siteUuid), "linked_dive_id" to ("dive_uuid" to diveUuid))))
        add("equipment", plain("equipment"))
        add("equipment_maintenance", plain("equipment_maintenance", mapOf("equipment_id" to ("equipment_uuid" to gearUuid))))
        add("certifications", plain("certifications", mapOf("previous_certification_id" to ("previous_certification_uuid" to certUuid))))
        add("goals", plain("goals", mapOf("related_certification_id" to ("related_certification_uuid" to certUuid))))
        add("species_goals", plain("species_goals"))

        add("dive_site_species", plain("dive_site_species", mapOf("dive_site_id" to ("dive_site_uuid" to siteUuid), "species_id" to ("species_uuid" to speciesUuid))))
        add("dive_equipment", plain("dive_equipment", mapOf("dive_id" to ("dive_uuid" to diveUuid), "equipment_id" to ("equipment_uuid" to gearUuid))))
        add("dive_signatures", store.query("SELECT * FROM dive_signatures ORDER BY id").map { s ->
            JSONObject().put("uuid", s.str("uuid")).put("dive_uuid", diveUuid[s.long("dive_id")]).put("role", s.str("role"))
                .put("signer_name", s.str("signer_name")).put("png_base64", Base64.encodeToString(s.values["png"] as ByteArray, Base64.NO_WRAP))
        })
        listOf("trip_destination_options", "trip_accommodation_options", "trip_planning_items", "trip_packing_items", "trip_budget_categories", "trip_costs")
            .forEach { add(it, plain(it, inTrip)) }
        add("trip_gear_items", plain("trip_gear_items", inTrip + ("linked_equipment_id" to ("equipment_uuid" to gearUuid))))
        add("trip_candidate_sites", plain("trip_candidate_sites", inTrip + ("linked_dive_site_id" to ("dive_site_uuid" to siteUuid))).onEach { o ->
            // The website has no notes field for these; its closest is "interesting facts".
            val notes = o.remove("notes")?.toString()
            if (notes != null) o.put("interesting_facts", listOfNotNull(o.optString("interesting_facts").ifBlank { null }, notes).joinToString("\n"))
        })
        return out
    }

    private fun uuids(table: String): Map<Long, String> =
        store.query("SELECT id, uuid FROM $table").associate { it.id to it.str("uuid").orEmpty() }

    /** Every filled-in column, minus phone-only ones, with ids swapped for uuids. */
    private fun plain(table: String, links: Map<String, Pair<String, Map<Long, String>>> = emptyMap()): List<JSONObject> =
        store.query("SELECT * FROM $table ORDER BY rowid").map { toJson(it, links) }

    private fun toJson(r: Record, links: Map<String, Pair<String, Map<Long, String>>> = emptyMap()) = JSONObject().apply {
        r.values.forEach { (key, value) ->
            when {
                value == null || key in NOT_EXPORTED -> Unit
                key in links -> links.getValue(key).let { (name, uuids) -> uuids[value as Long]?.let { put(name, it) } }
                else -> put(key, value)
            }
        }
    }

    /** Your own species, plus any catalogue species you want, have seen, or listed at a site. */
    private fun exportedSpecies(uuids: Map<Long, String>, all: Boolean): List<JSONObject> = store.query(
        """SELECT * FROM species s WHERE ${if (all) 1 else 0} OR is_catalogue = 0 OR is_wanted = 1 OR tracking_notes IS NOT NULL
             OR EXISTS (SELECT 1 FROM species_encounters e WHERE e.species_id = s.id)
             OR EXISTS (SELECT 1 FROM dive_site_species l WHERE l.species_id = s.id)
             OR EXISTS (SELECT 1 FROM species c WHERE c.parent_species_id = s.id)
           ORDER BY is_group DESC, id""",
    ).map { toJson(it, mapOf("parent_species_id" to ("parent_species_uuid" to uuids))) }

    private fun diveJson(d: Dive, siteUuid: Map<Long, String>, tripUuid: Map<Long, String>, trips: List<Record>) = JSONObject().apply {
        val day = d.startedAt?.toLocalDate()?.toString()
        put("uuid", d.extra.str("uuid"))
        put("source", if (d.isManual) "manual" else "computer_import")
        put("dive_number", d.number)
        putOpt("dive_date", day)
        if (d.hasTime) put("start_time", "%02d:%02d".format(java.util.Locale.ROOT, d.startedAt!!.hour, d.startedAt.minute))
        putOpt("duration_minutes", d.durationMinutes)
        putOpt("max_depth_m", d.maxDepthM)
        putOpt("avg_depth_m", d.avgDepthM)
        putOpt("dive_site_name", d.site)
        putOpt("dive_site_uuid", d.extra.long("dive_site_id")?.let { siteUuid[it] })
        // A dive on a trip's dates belongs to it unless another trip was picked.
        val trip = d.extra.long("trip_id") ?: trips.firstOrNull { day != null && day >= it.str("start_date")!! && day <= it.str("end_date")!! }?.id
        putOpt("trip_uuid", trip?.let { tripUuid[it] })
        listOf("access_type", "entry_method", "buddy", "dive_master", "dive_type", "visibility_m", "current", "swell", "surface_conditions", "ppo2")
            .forEach { putOpt(it, d.extra.values[it]) }
        putOpt("water_temp_c", d.waterTempC)
        putOpt("air_temp_c", d.extra.dbl("air_temp_c"))
        putOpt("gas_type", d.gasType)
        putOpt("nitrox_percentage", d.oxygenPercent)
        putOpt("cylinder_size", d.cylinderSize)
        putOpt("cylinder_unit", d.cylinderUnit)
        putOpt("start_pressure_bar", d.startPressureBar)
        putOpt("end_pressure_bar", d.endPressureBar)
        putOpt("notes", d.notes)
    }

    companion object {
        private val COUNTED = linkedMapOf(
            "Dives" to listOf("dives"), "Dive sites" to listOf("dive_sites"), "Trips" to listOf("trips"), "Species" to listOf("species"),
            "Sightings" to listOf("species_encounters"), "Bucket list" to listOf("bucket_list_items"), "Equipment" to listOf("equipment"),
            "Service records" to listOf("equipment_maintenance"), "Certifications" to listOf("certifications"), "Goals" to listOf("goals", "species_goals"),
        )
        private val NOT_EXPORTED = setOf("id", "created_at", "updated_at", "is_catalogue")

        fun fileName(): String = "divingos-export-${LocalDateTime.ofInstant(Instant.now(), ZoneId.systemDefault()).toLocalDate()}.json"
    }
}
