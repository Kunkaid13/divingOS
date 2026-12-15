package com.divingos.mobile.data

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import org.json.JSONArray

/**
 * Version 3: the rest of the website's modules (sites, species, certifications, goals, bucket list),
 * the website's dive and trip fields, and a uuid on every record so an export can be imported into
 * the website again and again without making duplicates.
 *
 * Columns have the website's names, so the export needs no translation.
 */
internal object SchemaV3 {
    /** Tables whose rows are exported; each gets a uuid. */
    private val OLD_TABLES = listOf(
        "dives", "equipment", "equipment_maintenance", "trips", "trip_planning_items", "trip_packing_items",
        "trip_gear_items", "trip_budget_categories", "trip_costs", "trip_candidate_sites",
    )
    private val NEW_TABLES = listOf(
        "dive_sites", "species", "dive_site_species", "species_encounters", "species_goals", "certifications", "goals",
        "bucket_list_items", "dive_equipment", "dive_signatures", "trip_destination_options", "trip_accommodation_options",
    )

    private val CREATE = listOf(
        """CREATE TABLE dive_sites (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            name TEXT NOT NULL, latitude REAL, longitude REAL, country TEXT, region TEXT, site_type TEXT, water_body_type TEXT,
            typical_depth_m REAL, description TEXT, access_info TEXT, hazards TEXT, conditions_notes TEXT, notes TEXT,
            is_favourite INTEGER NOT NULL DEFAULT 0, created_at INTEGER, updated_at INTEGER
        )""",
        """CREATE TABLE species (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            parent_species_id INTEGER REFERENCES species(id) ON DELETE SET NULL,
            is_group INTEGER NOT NULL DEFAULT 0, is_catalogue INTEGER NOT NULL DEFAULT 0,
            common_name TEXT NOT NULL, scientific_name TEXT, category TEXT, family TEXT, aliases TEXT, description TEXT, habitat TEXT,
            depth_range_min_m REAL, depth_range_max_m REAL, geographic_distribution TEXT, identification_notes TEXT,
            similar_species TEXT, typical_encounter_info TEXT, conservation_status TEXT, difficulty TEXT, notes TEXT,
            is_wanted INTEGER NOT NULL DEFAULT 0, tracking_notes TEXT, created_at INTEGER, updated_at INTEGER
        )""",
        """CREATE TABLE dive_site_species (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            dive_site_id INTEGER NOT NULL REFERENCES dive_sites(id) ON DELETE CASCADE,
            species_id INTEGER NOT NULL REFERENCES species(id) ON DELETE CASCADE,
            likelihood TEXT, notes TEXT, UNIQUE (dive_site_id, species_id)
        )""",
        """CREATE TABLE species_encounters (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            species_id INTEGER NOT NULL REFERENCES species(id) ON DELETE CASCADE,
            dive_id INTEGER REFERENCES dives(id) ON DELETE CASCADE,
            dive_site_id INTEGER REFERENCES dive_sites(id) ON DELETE SET NULL,
            encounter_date TEXT NOT NULL, notes TEXT, created_at INTEGER
        )""",
        "CREATE INDEX encounters_species ON species_encounters (species_id)",
        "CREATE INDEX encounters_dive ON species_encounters (dive_id)",
        """CREATE TABLE species_goals (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            title TEXT NOT NULL, target_count INTEGER NOT NULL, category_filter TEXT, target_date TEXT,
            status TEXT NOT NULL DEFAULT 'active', created_at INTEGER, updated_at INTEGER
        )""",
        """CREATE TABLE certifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            agency TEXT, name TEXT NOT NULL, certification_number TEXT, instructor_name TEXT, issue_date TEXT, expiry_date TEXT,
            previous_certification_id INTEGER REFERENCES certifications(id) ON DELETE SET NULL,
            prerequisites TEXT, skills TEXT, notes TEXT, created_at INTEGER, updated_at INTEGER
        )""",
        """CREATE TABLE goals (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            title TEXT NOT NULL, goal_type TEXT NOT NULL DEFAULT 'custom', target_count INTEGER, dive_type_filter TEXT,
            related_certification_id INTEGER REFERENCES certifications(id) ON DELETE SET NULL,
            target_date TEXT, status TEXT NOT NULL DEFAULT 'active', completed_at TEXT, notes TEXT, created_at INTEGER, updated_at INTEGER
        )""",
        """CREATE TABLE bucket_list_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            title TEXT NOT NULL, category TEXT NOT NULL DEFAULT 'Other', location_text TEXT,
            linked_dive_site_id INTEGER REFERENCES dive_sites(id) ON DELETE SET NULL,
            priority TEXT NOT NULL DEFAULT 'Someday', target_date TEXT, status TEXT NOT NULL DEFAULT 'not_started', notes TEXT,
            achieved_at TEXT, linked_dive_id INTEGER REFERENCES dives(id) ON DELETE SET NULL, created_at INTEGER, updated_at INTEGER
        )""",
        """CREATE TABLE dive_equipment (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            dive_id INTEGER NOT NULL REFERENCES dives(id) ON DELETE CASCADE,
            equipment_id INTEGER NOT NULL REFERENCES equipment(id) ON DELETE CASCADE, UNIQUE (dive_id, equipment_id)
        )""",
        """CREATE TABLE dive_signatures (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            dive_id INTEGER NOT NULL REFERENCES dives(id) ON DELETE CASCADE,
            role TEXT NOT NULL, signer_name TEXT NOT NULL, png BLOB NOT NULL, signed_at INTEGER NOT NULL, UNIQUE (dive_id, role)
        )""",
        """CREATE TABLE trip_destination_options (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            trip_id INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
            name TEXT NOT NULL, dive_quality_rating INTEGER, marine_life_rating INTEGER, conditions_rating INTEGER,
            travel_difficulty_rating INTEGER, cost_rating INTEGER, safety_rating INTEGER, accommodation_rating INTEGER,
            bucket_list_value_rating INTEGER, best_time_to_visit TEXT, notes TEXT, is_selected INTEGER NOT NULL DEFAULT 0
        )""",
        """CREATE TABLE trip_accommodation_options (
            id INTEGER PRIMARY KEY AUTOINCREMENT, uuid TEXT,
            trip_id INTEGER NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
            type TEXT NOT NULL DEFAULT 'Resort', name TEXT NOT NULL, price REAL, dive_package_included INTEGER, kitchen_available INTEGER,
            breakfast_included INTEGER, distance_to_dive_sites TEXT, pros TEXT, cons TEXT, is_selected INTEGER NOT NULL DEFAULT 0
        )""",
    )

    private val ADD_COLUMNS = mapOf(
        "dives" to """
            dive_site_id INTEGER REFERENCES dive_sites(id) ON DELETE SET NULL
            trip_id INTEGER REFERENCES trips(id) ON DELETE SET NULL
            no_time INTEGER NOT NULL DEFAULT 0
            access_type TEXT
            entry_method TEXT
            buddy TEXT
            dive_master TEXT
            dive_type TEXT
            water_temp_c REAL
            air_temp_c REAL
            visibility_m REAL
            "current" TEXT
            swell TEXT
            surface_conditions TEXT
            gas_type TEXT
            nitrox_percentage INTEGER
            cylinder_size REAL
            cylinder_unit TEXT
            start_pressure_bar REAL
            end_pressure_bar REAL
            ppo2 REAL
            updated_at INTEGER
        """,
        "trips" to """
            travel_companions TEXT
            trip_reason TEXT
            dream_dive TEXT
            best_time_to_visit TEXT
            alternative_destination TEXT
            destination_selection_notes TEXT
            departure_airport TEXT
            arrival_airport TEXT
            airline TEXT
            flight_cost REAL
            luggage_allowance TEXT
            dive_gear_allowance TEXT
            ground_transport_notes TEXT
            rental_vehicle_notes TEXT
            local_logistics_notes TEXT
            food_notes TEXT
            bookings TEXT
            required_certification TEXT
            required_specialties TEXT
            min_logged_dives_required INTEGER
            recommended_logged_dives INTEGER
            recent_diving_requirement TEXT
            experience_gaps TEXT
            dan_membership_active INTEGER
            dan_coverage_type TEXT
            dan_coverage_expiry TEXT
            travel_insurance_provider TEXT
            insurance_policy_number TEXT
            insurance_coverage_dates TEXT
            insurance_medical_coverage INTEGER
            insurance_dive_coverage INTEGER
            insurance_equipment_coverage INTEGER
            insurance_cancellation_coverage INTEGER
            emergency_fund_amount REAL
            backup_payment_method TEXT
            passport_valid INTEGER
            passport_expiry TEXT
            passport_copies_stored INTEGER
            visa_required INTEGER
            visa_type TEXT
            visa_status TEXT
            visa_deadline TEXT
            best_dive_notes TEXT
            worst_challenge_notes TEXT
            lessons_learned TEXT
            final_rating INTEGER
            would_return INTEGER
        """,
        "trip_candidate_sites" to """
            linked_dive_site_id INTEGER REFERENCES dive_sites(id) ON DELETE SET NULL
            avg_depth_m REAL
            dive_type TEXT
            rare_species TEXT
            seasonal_sightings TEXT
            personal_target_species TEXT
            water_temp_c REAL
            visibility_m REAL
            current_strength TEXT
            surface_conditions TEXT
            best_season TEXT
            min_logged_dives INTEGER
            special_training_required TEXT
            equipment_requirements TEXT
            site_history TEXT
            vessel_name TEXT
            year_built INTEGER
            year_sunk INTEGER
            sinking_reason TEXT
            wreck_background TEXT
            interesting_facts TEXT
            conservation_status TEXT
            marine_protected_area INTEGER
            threats_to_site TEXT
            conservation_projects TEXT
            personal_interest_reason TEXT
        """,
    )

    fun apply(db: SQLiteDatabase, context: Context) {
        CREATE.forEach(db::execSQL)
        ADD_COLUMNS.forEach { (table, columns) ->
            columns.trim().lines().forEach { db.execSQL("ALTER TABLE $table ADD COLUMN ${it.trim()}") }
        }
        OLD_TABLES.forEach { table ->
            db.execSQL("ALTER TABLE $table ADD COLUMN uuid TEXT")
            db.execSQL("UPDATE $table SET uuid = lower(hex(randomblob(16)))")
        }
        (OLD_TABLES + NEW_TABLES).forEach { table ->
            db.execSQL(
                """CREATE TRIGGER ${table}_uuid AFTER INSERT ON $table WHEN NEW.uuid IS NULL
                   BEGIN UPDATE $table SET uuid = lower(hex(randomblob(16))) WHERE rowid = NEW.rowid; END""",
            )
        }

        // Sites were only a name typed on a dive until now: give each one its own page and link its dives.
        db.execSQL(
            """INSERT INTO dive_sites (name, created_at)
               SELECT MIN(TRIM(site)), ${System.currentTimeMillis()} FROM dives WHERE TRIM(COALESCE(site, '')) <> '' GROUP BY LOWER(TRIM(site))""",
        )
        db.execSQL("UPDATE dives SET dive_site_id = (SELECT s.id FROM dive_sites s WHERE LOWER(s.name) = LOWER(TRIM(dives.site)))")

        seedCatalogue(db, context)
    }

    /** The website's official species catalogue (assets/species_catalogue.json). */
    private fun seedCatalogue(db: SQLiteDatabase, context: Context) {
        val rows = JSONArray(context.assets.open("species_catalogue.json").bufferedReader().use { it.readText() })
        for (i in 0 until rows.length()) {
            val o = rows.getJSONObject(i)
            db.insertOrThrow("species", null, ContentValues().apply {
                put("is_catalogue", 1)
                put("created_at", System.currentTimeMillis())
                o.keys().forEach { key ->
                    when (val v = o.get(key)) {
                        is Number -> put(key, v.toDouble())
                        else -> if (key != "parent") put(key, v.toString())
                    }
                }
            })
        }
    }
}
