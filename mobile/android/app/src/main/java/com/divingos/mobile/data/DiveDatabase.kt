package com.divingos.mobile.data

import android.content.ContentValues
import android.content.Context
import android.database.Cursor
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import java.time.LocalDateTime

/**
 * On-phone logbook. Dives are unique per (computer serial, fingerprint), so
 * downloading the same dives twice never duplicates them. The raw dive bytes
 * are kept so they can be re-parsed or uploaded to the website later.
 */
class DiveDatabase private constructor(context: Context) : SQLiteOpenHelper(context, "divingos.db", null, 2) {

    companion object {
        @Volatile private var instance: DiveDatabase? = null

        /** One helper per process, shared by the logbook, trip and equipment repositories. */
        fun get(context: Context): DiveDatabase =
            instance ?: synchronized(this) { instance ?: DiveDatabase(context.applicationContext).also { instance = it } }
    }

    override fun onConfigure(db: SQLiteDatabase) {
        db.setForeignKeyConstraintsEnabled(true)
    }

    override fun onCreate(db: SQLiteDatabase) {
        db.execSQL(
            """
            CREATE TABLE dives (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                number INTEGER NOT NULL DEFAULT 0,
                device_serial INTEGER,
                computer TEXT NOT NULL,
                fingerprint TEXT NOT NULL,
                started_at TEXT,
                duration_s INTEGER,
                max_depth REAL,
                avg_depth REAL,
                temp_min REAL,
                temp_max REAL,
                temp_surface REAL,
                water TEXT,
                dive_mode TEXT,
                gasmixes TEXT NOT NULL DEFAULT '[]',
                tanks TEXT NOT NULL DEFAULT '[]',
                samples TEXT NOT NULL DEFAULT '[]',
                raw BLOB,
                site TEXT,
                notes TEXT,
                imported_at INTEGER NOT NULL,
                UNIQUE (device_serial, fingerprint)
            )
            """.trimIndent()
        )
        db.execSQL("CREATE INDEX dives_started ON dives (started_at)")
        db.execSQL(
            """
            CREATE TABLE computers (
                serial INTEGER PRIMARY KEY,
                vendor TEXT NOT NULL,
                product TEXT NOT NULL,
                model INTEGER,
                firmware INTEGER,
                fingerprint TEXT,
                last_download INTEGER
            )
            """.trimIndent()
        )
        createTripAndEquipmentTables(db)
    }

    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) {
        if (oldVersion < 2) createTripAndEquipmentTables(db)
    }

    /** Version 2: equipment manager and trip planning (same shape as the website's tables, for future sync). */
    private fun createTripAndEquipmentTables(db: SQLiteDatabase) {
        listOf(
            """CREATE TABLE equipment (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                equipment_type TEXT NOT NULL,
                manufacturer TEXT,
                model TEXT,
                serial_number TEXT,
                purchase_date TEXT,
                purchase_price REAL,
                warranty_expires TEXT,
                supplier TEXT,
                status TEXT NOT NULL DEFAULT 'Active',
                notes TEXT,
                created_at INTEGER NOT NULL,
                updated_at INTEGER
            )""",
            """CREATE TABLE equipment_maintenance (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                equipment_id INTEGER NOT NULL REFERENCES equipment(id) ON DELETE CASCADE,
                maintenance_type TEXT NOT NULL,
                provider TEXT,
                service_date TEXT,
                cost REAL,
                notes TEXT,
                next_due_date TEXT,
                service_interval_days INTEGER,
                created_at INTEGER NOT NULL
            )""",
            "CREATE INDEX maintenance_equipment ON equipment_maintenance (equipment_id)",
            """CREATE TABLE trips (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                destination TEXT,
                country TEXT,
                region TEXT,
                start_date TEXT,
                end_date TEXT,
                status TEXT NOT NULL DEFAULT 'Planning',
                dive_operator TEXT,
                accommodation TEXT,
                transport TEXT,
                contacts TEXT,
                primary_quest TEXT,
                notes TEXT,
                current_savings REAL,
                created_at INTEGER NOT NULL,
                updated_at INTEGER
            )""",
            """CREATE TABLE trip_planning_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trip_id INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
                section TEXT NOT NULL,
                item_text TEXT NOT NULL,
                is_done INTEGER NOT NULL DEFAULT 0,
                sort_order INTEGER NOT NULL DEFAULT 0
            )""",
            """CREATE TABLE trip_packing_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trip_id INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
                item_name TEXT NOT NULL,
                is_packed INTEGER NOT NULL DEFAULT 0
            )""",
            """CREATE TABLE trip_gear_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trip_id INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
                item_name TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'owned',
                linked_equipment_id INTEGER REFERENCES equipment(id) ON DELETE SET NULL
            )""",
            """CREATE TABLE trip_budget_categories (
                trip_id INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
                category TEXT NOT NULL,
                planned_amount REAL NOT NULL,
                PRIMARY KEY (trip_id, category)
            )""",
            """CREATE TABLE trip_costs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trip_id INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
                category TEXT NOT NULL,
                description TEXT,
                amount REAL NOT NULL,
                cost_date TEXT
            )""",
            """CREATE TABLE trip_candidate_sites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                trip_id INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
                name TEXT NOT NULL,
                location_text TEXT,
                max_depth_m REAL,
                difficulty_level TEXT,
                min_certification TEXT,
                signature_species TEXT,
                notes TEXT,
                is_selected INTEGER NOT NULL DEFAULT 0
            )""",
        ).forEach { db.execSQL(it) }
    }

    /** Inserts the dive unless it is already in the log. Returns true when it was new. */
    fun insertIfNew(dive: Dive): Boolean {
        val values = ContentValues().apply {
            put("device_serial", dive.deviceSerial)
            put("computer", dive.computer)
            put("fingerprint", dive.fingerprint)
            put("started_at", dive.startedAt?.toString())
            put("duration_s", dive.durationS)
            put("max_depth", dive.maxDepthM)
            put("avg_depth", dive.avgDepthM)
            put("temp_min", dive.tempMinC)
            put("temp_max", dive.tempMaxC)
            put("temp_surface", dive.tempSurfaceC)
            put("water", dive.water)
            put("dive_mode", dive.diveMode)
            put("gasmixes", Dive.gasMixesToJson(dive.gasMixes))
            put("tanks", Dive.tanksToJson(dive.tanks))
            put("samples", Dive.samplesToJson(dive.samples))
            put("raw", dive.raw)
            put("imported_at", System.currentTimeMillis())
        }
        return writableDatabase.insertWithOnConflict("dives", null, values, SQLiteDatabase.CONFLICT_IGNORE) != -1L
    }

    /** Numbers dives 1..n in date order (the computer's own numbering isn't exposed by every model). */
    fun renumber() {
        writableDatabase.execSQL(
            """
            UPDATE dives SET number = (
                SELECT COUNT(*) FROM dives d2
                WHERE COALESCE(d2.started_at, '') < COALESCE(dives.started_at, '')
                   OR (COALESCE(d2.started_at, '') = COALESCE(dives.started_at, '') AND d2.id <= dives.id)
            )
            """.trimIndent()
        )
    }

    /** Dives whose date falls inside [from]..[to] (inclusive, ISO dates) — the dives logged on a trip. */
    fun divesBetween(from: String, to: String): List<Dive> = readableDatabase.rawQuery(
        "SELECT id, number, device_serial, computer, fingerprint, started_at, duration_s, max_depth, avg_depth, temp_min, temp_max, temp_surface, water, dive_mode, gasmixes, tanks, site, notes FROM dives WHERE substr(started_at, 1, 10) BETWEEN ? AND ? ORDER BY started_at",
        arrayOf(from, to),
    ).use { c -> generateSequence { if (c.moveToNext()) c.toDive(withProfile = false) else null }.toList() }

    fun listDives(): List<Dive> = readableDatabase.rawQuery(
        "SELECT id, number, device_serial, computer, fingerprint, started_at, duration_s, max_depth, avg_depth, temp_min, temp_max, temp_surface, water, dive_mode, gasmixes, tanks, site, notes FROM dives ORDER BY started_at DESC, id DESC",
        null,
    ).use { c -> generateSequence { if (c.moveToNext()) c.toDive(withProfile = false) else null }.toList() }

    fun getDive(id: Long): Dive? = readableDatabase.rawQuery(
        "SELECT id, number, device_serial, computer, fingerprint, started_at, duration_s, max_depth, avg_depth, temp_min, temp_max, temp_surface, water, dive_mode, gasmixes, tanks, site, notes, samples FROM dives WHERE id = ?",
        arrayOf(id.toString()),
    ).use { c -> if (c.moveToFirst()) c.toDive(withProfile = true) else null }

    fun updateDetails(id: Long, site: String?, notes: String?) {
        writableDatabase.update(
            "dives",
            ContentValues().apply {
                put("site", site?.trim()?.ifEmpty { null })
                put("notes", notes?.trim()?.ifEmpty { null })
            },
            "id = ?",
            arrayOf(id.toString()),
        )
    }

    fun deleteDive(id: Long) {
        writableDatabase.delete("dives", "id = ?", arrayOf(id.toString()))
        renumber()
    }

    fun fingerprintFor(serial: Long): String? = readableDatabase.rawQuery(
        "SELECT fingerprint FROM computers WHERE serial = ?", arrayOf(serial.toString()),
    ).use { if (it.moveToFirst()) it.getString(0) else null }

    /** Only called after a complete, successful download — a partial one must not move the marker forward. */
    fun saveComputer(serial: Long, vendor: String, product: String, model: Int?, firmware: Int?, newestFingerprint: String?) {
        val values = ContentValues().apply {
            put("serial", serial)
            put("vendor", vendor)
            put("product", product)
            put("model", model)
            put("firmware", firmware)
            put("last_download", System.currentTimeMillis())
            if (newestFingerprint != null) put("fingerprint", newestFingerprint)
        }
        val db = writableDatabase
        if (db.update("computers", values, "serial = ?", arrayOf(serial.toString())) == 0) {
            db.insert("computers", null, values)
        }
    }

    fun forgetFingerprint(serial: Long) {
        writableDatabase.execSQL("UPDATE computers SET fingerprint = NULL WHERE serial = ?", arrayOf(serial))
    }

    private fun Cursor.toDive(withProfile: Boolean): Dive = Dive(
        id = getLong(0),
        number = getInt(1),
        deviceSerial = if (isNull(2)) null else getLong(2),
        computer = getString(3),
        fingerprint = getString(4),
        startedAt = getStringOrNull(5)?.let { runCatching { LocalDateTime.parse(it) }.getOrNull() },
        durationS = if (isNull(6)) null else getInt(6),
        maxDepthM = getDoubleOrNull(7),
        avgDepthM = getDoubleOrNull(8),
        tempMinC = getDoubleOrNull(9),
        tempMaxC = getDoubleOrNull(10),
        tempSurfaceC = getDoubleOrNull(11),
        water = getStringOrNull(12),
        diveMode = getStringOrNull(13),
        gasMixes = Dive.parseGasMixes(org.json.JSONArray(getString(14))),
        tanks = Dive.parseTanks(org.json.JSONArray(getString(15))),
        site = getStringOrNull(16),
        notes = getStringOrNull(17),
        samples = if (withProfile) Dive.parseSamples(org.json.JSONArray(getString(18))) else emptyList(),
        raw = null,
    )

    private fun Cursor.getStringOrNull(i: Int): String? = if (isNull(i)) null else getString(i)
    private fun Cursor.getDoubleOrNull(i: Int): Double? = if (isNull(i)) null else getDouble(i)
}
