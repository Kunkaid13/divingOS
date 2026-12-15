package com.divingos.mobile.data

import android.content.ContentValues
import android.database.sqlite.SQLiteConstraintException
import android.util.Base64
import org.json.JSONObject
import java.time.Duration
import java.time.LocalDateTime
import java.time.LocalTime
import java.time.ZoneId

/**
 * Reads the file made by the website's Dive → Phone app page (src/Modules/AppImport/AppExportService.php).
 *
 * A record is matched by its uuid, then by what it obviously is (a dive at the same time, a site with the
 * same name); otherwise it is added. Matched records are merged value by value against the last version both
 * sides agreed on: changed only there, the website's value is used; changed only here, the phone's stays;
 * changed in both, the phone's stays unless the user lets the website win. An empty value on the website
 * never erases anything here, and nothing is deleted.
 */
class WebsiteImport(private val db: DiveDatabase) {
    private val store = RecordStore(db)

    class Section(val label: String) {
        var added = 0
        var updated = 0
        var unchanged = 0
        var skipped = 0
        /** Changes to what hangs off the records: gear used on dives, checklist steps, sightings… */
        var details = 0
        val names = mutableListOf<String>()
    }

    /** [conflicts]: records that differ on both sides, with the values in question. */
    class Result(val exportedAt: String, val sections: List<Section>, val conflicts: List<String>, val older: Boolean) {
        val added get() = sections.sumOf { it.added }
        val updated get() = sections.sumOf { it.updated }
        val changes get() = added + updated + sections.sumOf { it.details }
    }

    /** What an import would do: nothing is kept. */
    fun preview(text: String, websiteWins: Boolean): Result = parse(text).let { file -> store.rehearse { Run(file, websiteWins).run() } }

    fun import(text: String, websiteWins: Boolean): Result =
        parse(text).let { file -> store.transaction { Run(file, websiteWins).run() } }.also { db.renumber() }

    private fun parse(text: String): JSONObject {
        val file = runCatching { JSONObject(text.removePrefix("\uFEFF")) }.getOrNull()
        require(file?.optString("format") != "divingos-app-export") {
            "That file was made by this app, for the website. On the website, open Dive → Phone app and download the file for the phone."
        }
        require(file != null && file.optString("format") == FORMAT && file.optJSONObject("data") != null && TIMESTAMP.matches(file.optString("exported_at"))) {
            "That isn't a file from the website. On the website, open Dive → Phone app and download the file for the phone."
        }
        require(file.optInt("version") <= 1) { "That file was made by a newer version of the website. Update this app first (menu → App updates)." }
        return file
    }

    /** [links]: key in the file → (column, table it points to, required). [natural]: what identifies a record without a uuid match. */
    private class Spec(
        val table: String,
        val section: String,
        val natural: List<String> = emptyList(),
        val links: Map<String, Link> = emptyMap(),
        /** A link to the same table, set once all its rows exist: key in the file → column. */
        val self: Pair<String, String>? = null,
    )

    private class Link(val column: String, val table: String, val required: Boolean)

    private inner class Run(file: JSONObject, private val websiteWins: Boolean) {
        private val data = file.getJSONObject("data")
        private val exportedAt = file.getString("exported_at")
        private val mine = WebsiteExport(db).tables(wholeCatalogue = true)
        private val synced = store.query("SELECT * FROM website_sync").associateBy { it.str("table_name") + "/" + it.str("uuid") }
        private val ids = HashMap<String, HashMap<String, Long>>()
        /** A record's uuid before it took over the website's → the website's. */
        private val renamed = HashMap<String, String>()
        private val sections = LinkedHashMap<String, Section>()
        private val conflicts = mutableListOf<String>()
        private var older = false

        fun run(): Result {
            SPECS.forEach { spec ->
                if (spec.table != "trip_budget_categories") { // the one table without an id; nothing links to it
                    ids[spec.table] = HashMap(store.query("SELECT id, uuid FROM ${spec.table}").associate { it.str("uuid").orEmpty() to it.id })
                }
            }
            SPECS.forEach(::table)
            return Result(exportedAt, sections.values.filter { it.added + it.updated + it.unchanged + it.skipped + it.details > 0 }, conflicts, older)
        }

        private fun current(value: Any?): Any? = if (value is String) renamed[value] ?: value else value

        private fun table(spec: Spec) {
            val array = data.optJSONArray(spec.table) ?: return
            val rows = (0 until array.length()).mapNotNull { array.optJSONObject(it) }.filter { UUID.matches(it.optString("uuid")) }
            val section = sections.getOrPut(spec.section) { Section(spec.section) }
            val byUuid = mine[spec.table].orEmpty().associateBy { it.getString("uuid") }
            val main = spec.table in NAMED
            val unclaimed = (byUuid - rows.map { it.getString("uuid") }.toSet()).toMutableMap()

            rows.forEach { row ->
                val uuid = row.getString("uuid")
                val links = spec.links.mapValues { (key, link) -> row.optString(key).ifEmpty { null }?.let { ids[link.table]?.get(it) } }
                if (spec.links.any { (key, link) -> link.required && links[key] == null }) {
                    section.skipped++
                    return@forEach
                }
                val here = byUuid[uuid] ?: findSame(spec, row, unclaimed.values)?.also { found ->
                    val old = found.getString("uuid")
                    unclaimed.remove(old)
                    store.exec("UPDATE ${spec.table} SET uuid = ? WHERE uuid = ?", uuid, old)
                    ids[spec.table]?.let { known -> known.remove(old)?.let { known[uuid] = it } }
                    renamed[old] = uuid
                }
                if (here == null) {
                    if (insert(spec, row, links)) {
                        if (main) section.added++ else section.details++
                        if (main && section.names.size < 8) describe(row)?.let { section.names += it }
                        agree(spec.table, uuid, row)
                    } else {
                        section.skipped++
                    }
                } else if (merge(spec, uuid, row, here, links)) {
                    if (main) section.updated++ else section.details++
                } else if (main) {
                    section.unchanged++
                }
            }

            spec.self?.let { (key, column) ->
                rows.forEach { row ->
                    val id = ids[spec.table]?.get(row.getString("uuid"))
                    val target = ids[spec.table]?.get(row.optString(key))
                    if (id != null && target != null && id != target) store.exec("UPDATE ${spec.table} SET $column = ? WHERE id = ? AND $column IS NULL", target, id)
                }
            }
        }

        /** Returns true when something here changed. */
        private fun merge(spec: Spec, uuid: String, row: JSONObject, here: JSONObject, links: Map<String, Long?>): Boolean {
            if (spec.table == "dive_signatures") return false // a signature is never replaced
            val sync = synced[spec.table + "/" + uuid]
            val seenAt = sync?.str("seen_at")
            if (seenAt != null && seenAt > exportedAt) {
                older = true
                return false
            }
            val base = base(row, sync)
            val catalogue = spec.table == "species" && store.one("SELECT is_catalogue FROM species WHERE uuid = ?", uuid)?.bool("is_catalogue") == true
            val changes = LinkedHashMap<String, Any>()
            val disputed = mutableListOf<String>()
            for (key in row.keys()) {
                val theirs = row.get(key)
                if (theirs == JSONObject.NULL || key in IGNORED || key == spec.self?.first || (catalogue && key !in TRACKING)) continue
                if (if (key in spec.links) links[key] == null else !canStore(spec.table, key)) continue
                // A linked dive shows its site's name, so only a dive without a site page has a name of its own.
                if (key == "dive_site_name" && (row.has("dive_site_uuid") || here.has("dive_site_uuid"))) continue

                val ours = current(here.opt(key))
                if (same(key, theirs, ours)) continue
                val before = current(base?.invoke(key))
                when {
                    base != null && same(key, ours, before) -> changes[key] = theirs
                    base != null && same(key, theirs, before) -> Unit // only changed here
                    ours == null || (key.startsWith("is_") && number(ours) == 0.0) -> changes[key] = theirs
                    websiteWins -> changes[key] = theirs
                    else -> disputed += key
                }
            }
            if (changes.isNotEmpty()) update(spec, uuid, columns(spec, changes, here, links))
            if (disputed.isEmpty()) {
                agree(spec.table, uuid, row)
            } else {
                conflicts += (describe(row) ?: spec.section) + ": " + disputed.joinToString { it.removeSuffix("_uuid").removeSuffix("_m").removeSuffix("_c").replace('_', ' ') }
            }
            return changes.isNotEmpty()
        }

        /** The last version both sides agreed on: what the phone last sent or what it last took in, whichever is newer. */
        private fun base(row: JSONObject, sync: Record?): ((String) -> Any?)? {
            val wasAt = row.optString("was_at")
            if (wasAt.isNotEmpty() && wasAt > sync?.str("seen_at").orEmpty()) {
                val was = row.optJSONObject("was") ?: JSONObject()
                return { key -> (if (was.has(key)) was.get(key) else row.opt(key)).takeIf { it != JSONObject.NULL } }
            }
            val last = sync?.str("row_json")?.let(::JSONObject) ?: return null
            return { key -> last.opt(key).takeIf { it != JSONObject.NULL } }
        }

        private fun agree(table: String, uuid: String, row: JSONObject) {
            val kept = JSONObject(row.toString()).apply { listOf("was", "was_at", "png_base64").forEach { remove(it) } }
            store.exec("INSERT OR REPLACE INTO website_sync (table_name, uuid, row_json, seen_at) VALUES (?, ?, ?, ?)", table, uuid, kept.toString(), exportedAt)
        }

        private fun insert(spec: Spec, row: JSONObject, links: Map<String, Long?>): Boolean {
            val uuid = row.getString("uuid")
            val given = LinkedHashMap<String, Any>()
            for (key in row.keys()) {
                val value = row.get(key)
                if (value == JSONObject.NULL || key in IGNORED || key == spec.self?.first) continue
                if (if (key in spec.links) links[key] != null else canStore(spec.table, key)) given[key] = value
            }
            val values = columns(spec, given, JSONObject(), links).toMutableMap()
            values["uuid"] = uuid
            when (spec.table) {
                "dives" -> {
                    if (values["started_at"] == null) return false
                    values["computer"] = if (row.optString("source") == "manual") "" else "Website"
                    values["fingerprint"] = FINGERPRINT + uuid
                    values["imported_at"] = System.currentTimeMillis()
                }
                "dive_signatures" -> {
                    values["png"] = runCatching { Base64.decode(row.optString("png_base64"), Base64.DEFAULT) }.getOrNull()?.takeIf { it.isNotEmpty() } ?: return false
                    values["signed_at"] = runCatching { LocalDateTime.parse(row.optString("signed_at").replace(' ', 'T')).atZone(ZoneId.systemDefault()).toInstant().toEpochMilli() }
                        .getOrDefault(System.currentTimeMillis())
                }
            }
            return try {
                val id = store.save(spec.table, 0, values)
                ids[spec.table]?.put(uuid, id)
                true
            } catch (e: SQLiteConstraintException) {
                false // no name, or a second entry for something that can only be there once
            }
        }

        private fun update(spec: Spec, uuid: String, values: Map<String, Any?>) {
            val cv = ContentValues()
            values.forEach { (column, v) ->
                when (v) {
                    null -> cv.putNull(column)
                    is Boolean -> cv.put(column, if (v) 1 else 0)
                    is Int -> cv.put(column, v)
                    is Long -> cv.put(column, v)
                    is Number -> cv.put(column, v.toDouble())
                    else -> cv.put(column, v.toString())
                }
            }
            if ("updated_at" in store.columnsOf(spec.table)) cv.put("updated_at", System.currentTimeMillis())
            db.writableDatabase.update(spec.table, cv, "uuid = ?", arrayOf(uuid))
        }

        // ---- The file's keys and this database's columns ----

        private fun canStore(table: String, key: String) =
            key !in NOT_TAKEN && (key in store.columnsOf(table) || (table == "dives" && key in DIVE_KEYS))

        private fun columns(spec: Spec, given: Map<String, Any>, here: JSONObject, links: Map<String, Long?>): Map<String, Any?> {
            val out = LinkedHashMap<String, Any?>()
            given.forEach { (key, raw) ->
                val value = if (raw is String) raw.replace("\r\n", "\n") else raw
                val link = spec.links[key]
                when {
                    link != null -> out[link.column] = links[key]
                    spec.table != "dives" -> out[key] = value
                    key == "duration_minutes" -> out["duration_s"] = number(value)?.let { Math.round(it * 60).toInt() }
                    key == "max_depth_m" -> out["max_depth"] = value
                    key == "avg_depth_m" -> out["avg_depth"] = value
                    key == "dive_site_name" -> out["site"] = value
                    key != "dive_date" && key != "start_time" -> out[key] = value
                }
            }
            if (spec.table == "dives" && ("dive_date" in given || "start_time" in given)) {
                val date = (given["dive_date"] ?: here.opt("dive_date"))?.toString()
                val time = (given["start_time"] ?: here.opt("start_time"))?.toString()?.take(5)
                val at = runCatching { LocalDateTime.parse("${date}T${time ?: "00:00"}") }.getOrNull()
                if (at != null) {
                    out["started_at"] = at.toString()
                    out["no_time"] = if (time == null) 1 else 0
                }
            }
            // Candidate-site notes are exported as part of "interesting facts", so they now come back inside it.
            if (spec.table == "trip_candidate_sites" && "interesting_facts" in given) out["notes"] = null
            return out
        }

        // ---- Matching ----

        private fun findSame(spec: Spec, row: JSONObject, candidates: Collection<JSONObject>): JSONObject? {
            if (candidates.isEmpty()) return null
            when (spec.table) {
                "dives" -> return sameDive(row, candidates)
                "species" -> return listOf("scientific_name", "common_name").firstNotNullOfOrNull { key ->
                    val uuid = row.optString(key).ifBlank { null }?.let { store.speciesByName(it) }?.str("uuid")
                    candidates.firstOrNull { it.getString("uuid") == uuid }
                }
                "equipment" -> row.optString("serial_number").ifBlank { null }?.let { serial ->
                    candidates.firstOrNull { it.optString("serial_number").equals(serial, ignoreCase = true) }?.let { return it }
                }
            }
            // The dive is part of what a sighting is, even though a sighting can do without one.
            val keys = spec.natural + spec.links.filter { it.value.required }.keys + (if (spec.table == "species_encounters") listOf("dive_uuid") else emptyList())
            return candidates.firstOrNull { c -> keys.all { key -> same(key, row.opt(key), current(c.opt(key)), ignoreCase = true) } }
        }

        /** Same day and a start within 10 minutes; without start times, the same depth and length. The website's rule. */
        private fun sameDive(row: JSONObject, candidates: Collection<JSONObject>): JSONObject? {
            val sameDay = candidates.filter { it.has("dive_date") && it.optString("dive_date") == row.optString("dive_date") }
            fun time(o: JSONObject) = runCatching { LocalTime.parse(o.optString("start_time")) }.getOrNull()
            val start = time(row)
            if (start != null) {
                val close = sameDay.mapNotNull { d -> time(d)?.let { d to Math.abs(Duration.between(it, start).seconds) } }.filter { it.second <= 600 }
                close.minByOrNull { it.second }?.let { return it.first }
            }
            val depth = row.optDoubleOrNull("max_depth_m") ?: return null
            val minutes = row.optDoubleOrNull("duration_minutes") ?: return null
            return sameDay.firstOrNull {
                (start == null || time(it) == null) &&
                    Math.abs((it.optDoubleOrNull("max_depth_m") ?: -99.0) - depth) <= 0.21 && Math.abs((it.optDoubleOrNull("duration_minutes") ?: -99.0) - minutes) <= 1
            }
        }
    }

    companion object {
        const val FORMAT = "divingos-website-export"

        /** Start of the fingerprint of a dive that came from the website, so a later download can complete it. */
        const val FINGERPRINT = "website-"

        private val TIMESTAMP = Regex("""\d{4}-\d\d-\d\d \d\d:\d\d:\d\d""")
        private val UUID = Regex("[A-Za-z0-9-]{8,64}")

        /** Not values of the record. The phone numbers dives by date, so the website's numbers are left alone. */
        private val IGNORED = setOf("uuid", "was", "was_at", "source", "dive_number", "png_base64", "signed_at")
        private val NOT_TAKEN = setOf("id", "number", "created_at", "updated_at", "is_catalogue", "computer", "fingerprint", "device_serial", "raw", "samples")
        private val TRACKING = setOf("is_wanted", "tracking_notes")
        private val DIVE_KEYS = setOf("dive_date", "start_time", "duration_minutes", "max_depth_m", "avg_depth_m", "dive_site_name")
        private val NAMED = setOf("dives", "dive_sites", "trips", "species", "equipment", "certifications", "goals", "species_goals", "bucket_list_items")

        private val TRIP = mapOf("trip_uuid" to Link("trip_id", "trips", true))

        /** In this order, so everything a record links to comes first. */
        private val SPECS = listOf(
            Spec("dive_sites", "Dive sites", listOf("name")),
            Spec("species", "Species and sightings", self = "parent_species_uuid" to "parent_species_id"),
            Spec("dive_site_species", "Dive sites", links = mapOf("dive_site_uuid" to Link("dive_site_id", "dive_sites", true), "species_uuid" to Link("species_id", "species", true))),
            Spec("equipment", "Equipment and servicing", listOf("equipment_type", "manufacturer", "model", "serial_number")),
            Spec("equipment_maintenance", "Equipment and servicing", listOf("service_date", "maintenance_type"), mapOf("equipment_uuid" to Link("equipment_id", "equipment", true))),
            Spec("trips", "Trips", listOf("name", "start_date")),
            Spec("trip_destination_options", "Trips", listOf("name"), TRIP),
            Spec("trip_candidate_sites", "Trips", listOf("name"), TRIP + ("dive_site_uuid" to Link("linked_dive_site_id", "dive_sites", false))),
            Spec("trip_accommodation_options", "Trips", listOf("name"), TRIP),
            Spec("trip_planning_items", "Trips", listOf("item_text"), TRIP),
            Spec("trip_packing_items", "Trips", listOf("item_name"), TRIP),
            Spec("trip_gear_items", "Trips", listOf("item_name"), TRIP + ("equipment_uuid" to Link("linked_equipment_id", "equipment", false))),
            Spec("trip_budget_categories", "Trips", listOf("category"), TRIP),
            Spec("trip_costs", "Trips", listOf("cost_date", "amount", "description"), TRIP),
            Spec("dives", "Dives", links = mapOf("dive_site_uuid" to Link("dive_site_id", "dive_sites", false), "trip_uuid" to Link("trip_id", "trips", false))),
            Spec("dive_equipment", "Dives", links = mapOf("dive_uuid" to Link("dive_id", "dives", true), "equipment_uuid" to Link("equipment_id", "equipment", true))),
            Spec("dive_signatures", "Dives", listOf("role"), mapOf("dive_uuid" to Link("dive_id", "dives", true))),
            Spec("species_encounters", "Species and sightings", listOf("encounter_date"), mapOf(
                "species_uuid" to Link("species_id", "species", true), "dive_uuid" to Link("dive_id", "dives", false), "dive_site_uuid" to Link("dive_site_id", "dive_sites", false))),
            Spec("certifications", "Certifications", listOf("name", "issue_date"), self = "previous_certification_uuid" to "previous_certification_id"),
            Spec("goals", "Goals", listOf("title", "goal_type"), mapOf("related_certification_uuid" to Link("related_certification_id", "certifications", false))),
            Spec("species_goals", "Goals", listOf("title")),
            Spec("bucket_list_items", "Bucket list", listOf("title"), mapOf(
                "dive_site_uuid" to Link("linked_dive_site_id", "dive_sites", false), "dive_uuid" to Link("linked_dive_id", "dives", false))),
        )

        private fun number(v: Any?): Double? = when (v) {
            is Boolean -> if (v) 1.0 else 0.0
            is Number -> v.toDouble()
            is String -> v.toDoubleOrNull()
            else -> null
        }

        /** The website rounds what it stores, so measurements only count as different from a tenth up. */
        private fun same(key: String, a: Any?, b: Any?, ignoreCase: Boolean = false): Boolean {
            val x = a.takeIf { it != JSONObject.NULL && it?.toString()?.isBlank() != true }
            val y = b.takeIf { it != JSONObject.NULL && it?.toString()?.isBlank() != true }
            if (x == null || y == null) return x == null && y == null
            if (x !is String || y !is String) {
                val p = number(x)
                val q = number(y)
                if (p != null && q != null) return Math.abs(p - q) < if (key.endsWith("_m") || key.endsWith("_c") || key.endsWith("_bar")) 0.051 else 0.000001
            }
            fun clean(v: Any) = v.toString().replace("\r\n", "\n").trim().let { if (TIMESTAMP.matches(it.replace('T', ' '))) it.replace('T', ' ') else it }
            return clean(x).equals(clean(y), ignoreCase)
        }

        private fun describe(row: JSONObject): String? {
            if (row.has("dive_date")) return listOf("Dive", row.optString("dive_date"), row.optString("dive_site_name")).filter { it.isNotEmpty() }.joinToString(" ")
            if (row.has("equipment_type")) return listOf(row.optString("manufacturer"), row.optString("model")).filter { it.isNotEmpty() }.joinToString(" ").ifEmpty { row.optString("equipment_type") }
            return listOf("name", "common_name", "title", "item_name", "item_text", "description", "category", "service_date", "encounter_date")
                .firstNotNullOfOrNull { key -> row.optString(key).ifBlank { null } }?.take(60)
        }
    }
}
