package com.divingos.mobile.data

import android.content.ContentValues
import android.database.Cursor
import java.time.LocalDate

/** One database row, by column name. Used where a screen is a form over a table rather than logic of its own. */
class Record(val values: Map<String, Any?>) {
    val id: Long get() = (values["id"] as? Long) ?: 0L
    fun str(key: String): String? = values[key]?.toString()?.ifBlank { null }
    fun dbl(key: String): Double? = (values[key] as? Number)?.toDouble()
    fun int(key: String): Int? = (values[key] as? Number)?.toInt()
    fun long(key: String): Long? = (values[key] as? Number)?.toLong()
    fun bool(key: String): Boolean = (int(key) ?: 0) != 0
    fun date(key: String): LocalDate? = str(key)?.let { runCatching { LocalDate.parse(it.take(10)) }.getOrNull() }

    companion object {
        val EMPTY = Record(emptyMap())
    }
}

internal fun Cursor.toRecord(): Record = Record(
    (0 until columnCount).associate { i ->
        getColumnName(i) to when (getType(i)) {
            Cursor.FIELD_TYPE_NULL -> null
            Cursor.FIELD_TYPE_INTEGER -> getLong(i)
            Cursor.FIELD_TYPE_FLOAT -> getDouble(i)
            Cursor.FIELD_TYPE_BLOB -> getBlob(i)
            else -> getString(i)
        }
    },
)

class RecordStore(private val helper: DiveDatabase) {
    private val db get() = helper.writableDatabase
    private val columns = HashMap<String, Set<String>>()

    fun query(sql: String, vararg args: Any?): List<Record> =
        helper.readableDatabase.rawQuery(sql, args.map { it.toString() }.toTypedArray())
            .use { c -> generateSequence { if (c.moveToNext()) c.toRecord() else null }.toList() }

    fun one(sql: String, vararg args: Any?): Record? = query(sql, *args).firstOrNull()
    fun count(sql: String, vararg args: Any?): Int = (one(sql, *args)?.values?.values?.firstOrNull() as? Number)?.toInt() ?: 0
    fun find(table: String, id: Long): Record? = one("SELECT * FROM $table WHERE id = ?", id)

    /** Adds the row when [id] is 0, otherwise updates it. Blank text is stored as null. Returns the row's id. */
    fun save(table: String, id: Long, values: Map<String, Any?>): Long {
        val known = columnsOf(table)
        val cv = ContentValues()
        values.forEach { (key, v) ->
            require(key in known) { "No column $key in $table" }
            when (v) {
                null -> cv.putNull(key)
                is String -> v.clean().let { if (it == null && key != "computer") cv.putNull(key) else cv.put(key, it.orEmpty()) }
                is Boolean -> cv.put(key, if (v) 1 else 0)
                is Int -> cv.put(key, v)
                is Long -> cv.put(key, v)
                is Double -> cv.put(key, v)
                is LocalDate -> cv.put(key, v.toString())
                is ByteArray -> cv.put(key, v)
                else -> error("Can't store ${v::class}")
            }
        }
        val now = System.currentTimeMillis()
        if ("updated_at" in known) cv.put("updated_at", now)
        if (id != 0L) {
            db.update(table, cv, "id = ?", arrayOf(id.toString()))
            return id
        }
        if ("created_at" in known) cv.put("created_at", now)
        return db.insertOrThrow(table, null, cv)
    }

    fun delete(table: String, id: Long) {
        db.delete(table, "id = ?", arrayOf(id.toString()))
    }

    fun exec(sql: String, vararg args: Any?) = db.execSQL(sql, args)

    fun <T> transaction(block: () -> T): T {
        db.beginTransaction()
        try {
            return block().also { db.setTransactionSuccessful() }
        } finally {
            db.endTransaction()
        }
    }

    /** Runs [block] for its result only: everything it writes is undone. */
    fun <T> rehearse(block: () -> T): T {
        db.beginTransaction()
        try {
            return block()
        } finally {
            db.endTransaction()
        }
    }

    fun columnsOf(table: String): Set<String> = synchronized(columns) {
        columns.getOrPut(table) { query("PRAGMA table_info($table)").mapNotNull { it.str("name") }.toSet() }
    }

    // ---- Dive sites ----

    fun sites(): List<Record> = query(
        """SELECT s.*, (SELECT COUNT(*) FROM dives d WHERE d.dive_site_id = s.id) AS dive_count,
                  (SELECT COUNT(*) FROM dive_site_species l WHERE l.dive_site_id = s.id) AS species_count
           FROM dive_sites s ORDER BY s.is_favourite DESC, s.name COLLATE NOCASE""",
    )

    fun siteByName(name: String): Record? = one("SELECT * FROM dive_sites WHERE LOWER(name) = LOWER(TRIM(?)) LIMIT 1", name)

    fun siteSpecies(siteId: Long): List<Record> = query(
        """SELECT l.id AS link_id, l.likelihood, s.*,
                  (SELECT COUNT(*) FROM species_encounters e WHERE e.species_id = s.id) AS encounter_count,
                  (SELECT COUNT(*) FROM species_encounters e LEFT JOIN dives d ON d.id = e.dive_id
                    WHERE e.species_id = s.id AND (e.dive_site_id = l.dive_site_id OR d.dive_site_id = l.dive_site_id)) AS seen_here
           FROM dive_site_species l JOIN species s ON s.id = l.species_id WHERE l.dive_site_id = ?
           ORDER BY CASE l.likelihood WHEN 'Common' THEN 0 WHEN 'Occasional' THEN 1 WHEN 'Seasonal' THEN 2 WHEN 'Rare' THEN 3 ELSE 4 END,
                    s.common_name COLLATE NOCASE""",
        siteId,
    )

    fun linkSpecies(siteId: Long, speciesId: Long, likelihood: String?): Boolean {
        val link = one("SELECT id FROM dive_site_species WHERE dive_site_id = ? AND species_id = ?", siteId, speciesId)
        if (link != null) {
            if (likelihood != null) save("dive_site_species", link.id, mapOf("likelihood" to likelihood))
            return false
        }
        save("dive_site_species", 0, mapOf("dive_site_id" to siteId, "species_id" to speciesId, "likelihood" to likelihood))
        return true
    }

    // ---- Species ----

    fun species(): List<Record> = query(
        """SELECT s.*, (SELECT COUNT(*) FROM species_encounters e WHERE e.species_id = s.id) AS encounter_count,
                  (SELECT MIN(e.encounter_date) FROM species_encounters e WHERE e.species_id = s.id) AS first_sighting
           FROM species s ORDER BY s.common_name COLLATE NOCASE""",
    )

    fun speciesById(id: Long): Record? = species().firstOrNull { it.id == id }

    /** Matches the common name, the scientific name or any other name. */
    fun speciesByName(name: String): Record? = one(
        """SELECT * FROM species WHERE LOWER(common_name) = LOWER(?1) OR LOWER(scientific_name) = LOWER(?1)
             OR '; ' || LOWER(COALESCE(aliases, '')) || ';' LIKE '%; ' || LOWER(?1) || ';%'
           ORDER BY is_catalogue LIMIT 1""",
        name.trim(),
    )

    fun sightings(speciesId: Long): List<Record> = query(
        """SELECT e.*, d.number AS dive_number, COALESCE(ds.name, d.site, es.name) AS place
           FROM species_encounters e LEFT JOIN dives d ON d.id = e.dive_id
           LEFT JOIN dive_sites ds ON ds.id = d.dive_site_id LEFT JOIN dive_sites es ON es.id = e.dive_site_id
           WHERE e.species_id = ? ORDER BY e.encounter_date DESC, e.id DESC""",
        speciesId,
    )

    // ---- What a dive is linked to ----

    fun diveSpecies(diveId: Long): List<Record> =
        query("SELECT DISTINCT s.* FROM species_encounters e JOIN species s ON s.id = e.species_id WHERE e.dive_id = ? ORDER BY s.common_name", diveId)

    fun diveGear(diveId: Long): List<Record> =
        query("SELECT e.* FROM dive_equipment de JOIN equipment e ON e.id = de.equipment_id WHERE de.dive_id = ? ORDER BY e.equipment_type", diveId)

    fun signatures(diveId: Long): List<Record> = query("SELECT * FROM dive_signatures WHERE dive_id = ? ORDER BY role", diveId)

    /** Adds and removes only the differences, so a sighting's own notes survive an unrelated edit. */
    fun setDiveSpecies(diveId: Long, speciesIds: Set<Long>, date: String) {
        val have = query("SELECT species_id FROM species_encounters WHERE dive_id = ?", diveId).mapNotNull { it.long("species_id") }.toSet()
        (have - speciesIds).forEach { exec("DELETE FROM species_encounters WHERE dive_id = ? AND species_id = ?", diveId, it) }
        (speciesIds - have).forEach { save("species_encounters", 0, mapOf("species_id" to it, "dive_id" to diveId, "encounter_date" to date)) }
        exec("UPDATE species_encounters SET encounter_date = ? WHERE dive_id = ?", date, diveId)
    }

    fun setDiveGear(diveId: Long, equipmentIds: Set<Long>) {
        val have = query("SELECT equipment_id FROM dive_equipment WHERE dive_id = ?", diveId).mapNotNull { it.long("equipment_id") }.toSet()
        (have - equipmentIds).forEach { exec("DELETE FROM dive_equipment WHERE dive_id = ? AND equipment_id = ?", diveId, it) }
        (equipmentIds - have).forEach { save("dive_equipment", 0, mapOf("dive_id" to diveId, "equipment_id" to it)) }
    }

    // ---- Progress ----

    fun certifications(): List<Record> = query("SELECT * FROM certifications ORDER BY issue_date IS NULL, issue_date, id")

    fun bucketList(): List<Record> = query(
        """SELECT b.*, s.name AS site_name, d.number AS dive_number, substr(d.started_at, 1, 10) AS dive_date
           FROM bucket_list_items b LEFT JOIN dive_sites s ON s.id = b.linked_dive_site_id LEFT JOIN dives d ON d.id = b.linked_dive_id
           ORDER BY b.status = 'done', CASE b.priority WHEN 'High' THEN 0 WHEN 'Next Trip' THEN 1 ELSE 2 END, b.id DESC""",
    )

    fun goals(): List<GoalProgress> {
        val goals = query("SELECT * FROM goals ORDER BY id DESC").map { progress(it) }
        val speciesGoals = query("SELECT * FROM species_goals ORDER BY id DESC").map { g ->
            val category = g.str("category_filter")
            val seen = "SELECT COUNT(DISTINCT s.id) FROM species s JOIN species_encounters e ON e.species_id = s.id"
            val current = if (category == null) count(seen) else count("$seen WHERE s.category = ?", category)
            GoalProgress(g, true, current, g.int("target_count") ?: 1, null)
        }
        return (goals + speciesGoals).sortedBy { if (it.abandoned) 2 else if (it.achieved) 1 else 0 }
    }

    /** Computed from the log, never stored, exactly as the website does it. */
    private fun progress(g: Record): GoalProgress {
        val target = g.int("target_count")
        fun nth(sql: String, n: Int, vararg args: Any?) = one("$sql LIMIT 1 OFFSET ${(n - 1).coerceAtLeast(0)}", *args)?.str("day")
        return when (g.str("goal_type")) {
            "dive_count" -> {
                val n = count("SELECT COUNT(*) FROM dives")
                val t = target ?: 1
                GoalProgress(g, false, n, t, if (n >= t) nth("SELECT substr(started_at, 1, 10) AS day FROM dives ORDER BY started_at", t) else null)
            }
            "dive_type_count" -> {
                val type = g.str("dive_type_filter") ?: ""
                val n = count("SELECT COUNT(*) FROM dives WHERE dive_type = ?", type)
                val t = target ?: 1
                GoalProgress(g, false, n, t, if (n >= t) nth("SELECT substr(started_at, 1, 10) AS day FROM dives WHERE dive_type = ? ORDER BY started_at", t, type) else null)
            }
            "trip_count" -> {
                val n = count("SELECT COUNT(*) FROM trips WHERE status = 'Completed'")
                val t = target ?: 1
                GoalProgress(g, false, n, t, if (n >= t) nth("SELECT start_date AS day FROM trips WHERE status = 'Completed' ORDER BY start_date", t) else null)
            }
            "certification" -> {
                val cert = g.long("related_certification_id")?.let { find("certifications", it) }
                GoalProgress(g, false, if (cert != null) 1 else 0, 1, cert?.str("issue_date"))
            }
            else -> GoalProgress(g, false, if (g.str("completed_at") != null) 1 else 0, 1, g.str("completed_at")?.take(10))
        }
    }
}

class GoalProgress(val goal: Record, val isSpeciesGoal: Boolean, val current: Int, val target: Int, val completedOn: String?) {
    val achieved get() = current >= target
    val abandoned get() = goal.str("status") == "abandoned"
    val fraction get() = if (target > 0) (current.toFloat() / target).coerceIn(0f, 1f) else 0f
}
