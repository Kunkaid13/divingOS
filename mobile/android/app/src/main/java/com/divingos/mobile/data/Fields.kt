package com.divingos.mobile.data

enum class FieldType { TEXT, LONG, NUMBER, WHOLE, MONEY, DATE, TIME, YES_NO, CHOICE }

/**
 * One input on a form. [key] is the database column. A CHOICE with [blank] set can be left empty,
 * shown as that text. Fields with the same [section] are grouped under it.
 */
class Field(
    val key: String,
    val label: String,
    val type: FieldType = FieldType.TEXT,
    val options: List<String> = emptyList(),
    val blank: String? = null,
    val section: String? = null,
    val required: Boolean = false,
    val min: Double? = 0.0,
    val max: Double? = null,
    val display: (String) -> String = { it },
)

/** The same lists and limits as the website's services. */
object Forms {
    val DIVE_TYPES = listOf("Recreational", "Training", "Technical", "Night", "Wreck", "Drift", "Deep", "Cave", "Ice", "Other")
    val SPECIES_CATEGORIES = listOf("Fish", "Shark", "Ray", "Turtle", "Mammal", "Cephalopod", "Crustacean", "Mollusc", "Coral", "Flora", "Other")
    val LIKELIHOODS = listOf("Common", "Occasional", "Rare", "Seasonal")
    val GOAL_TYPES = linkedMapOf(
        "dive_count" to "Number of dives",
        "dive_type_count" to "Dives of one type",
        "trip_count" to "Completed trips",
        "certification" to "Earn a certification",
        "species_count" to "Species seen",
        "custom" to "Something else",
    )
    val BUCKET_STATUS = mapOf("not_started" to "Not started", "planned" to "Planned", "done" to "Done")
    const val FREQUENTLY_SEEN = 5
    const val EXPIRING_SOON_DAYS = 60L

    private fun choice(key: String, label: String, options: List<String>, section: String? = null, blank: String? = "Not set") =
        Field(key, label, FieldType.CHOICE, options, blank = blank, section = section)

    // Weather and tide are left out on purpose.
    val DIVE = listOf(
        Field("dive_date", "Date", FieldType.DATE, required = true, section = "The dive"),
        Field("start_time", "Start time (24-hour, e.g. 08:30)", FieldType.TIME, section = "The dive"),
        Field("duration_minutes", "Duration (minutes)", FieldType.WHOLE, max = 1440.0, section = "The dive"),
        Field("max_depth", "Maximum depth (m)", FieldType.NUMBER, max = 350.0, section = "The dive"),
        Field("avg_depth", "Average depth (m)", FieldType.NUMBER, max = 350.0, section = "The dive"),
        choice("dive_type", "Dive type", DIVE_TYPES, "The dive"),
        Field("access_type", "Access", FieldType.CHOICE, listOf("shore", "boat"), "Not set", "The dive", display = { it.replaceFirstChar(Char::uppercase) }),
        choice("entry_method", "Entry method", listOf("Giant stride", "Backward roll", "Beach walk-in", "Ladder", "Seated entry"), "The dive"),
        Field("buddy", "Buddy", section = "People"),
        Field("dive_master", "Dive master", section = "People"),
        Field("water_temp_c", "Water temperature (°C)", FieldType.NUMBER, min = -3.0, max = 45.0, section = "Conditions"),
        Field("air_temp_c", "Air temperature (°C)", FieldType.NUMBER, min = -60.0, max = 60.0, section = "Conditions"),
        Field("visibility_m", "Visibility (m)", FieldType.NUMBER, max = 200.0, section = "Conditions"),
        choice("current", "Current", listOf("None", "Mild", "Moderate", "Strong"), "Conditions"),
        choice("swell", "Swell", listOf("None", "Small", "Moderate", "Large"), "Conditions"),
        Field("surface_conditions", "Surface conditions", section = "Conditions"),
        choice("gas_type", "Gas", listOf("Air", "Nitrox", "Trimix", "Oxygen", "Other"), "Gas"),
        Field("nitrox_percentage", "Oxygen (%)", FieldType.WHOLE, max = 100.0, section = "Gas"),
        Field("cylinder_size", "Cylinder size", FieldType.NUMBER, max = 999.0, section = "Gas"),
        Field("cylinder_unit", "Cylinder unit", FieldType.CHOICE, listOf("liters", "cuft"), "Not set", "Gas", display = { if (it == "cuft") "Cubic feet" else "Litres" }),
        Field("start_pressure_bar", "Start pressure (bar)", FieldType.NUMBER, max = 400.0, section = "Gas"),
        Field("end_pressure_bar", "End pressure (bar)", FieldType.NUMBER, max = 400.0, section = "Gas"),
        Field("ppo2", "ppO₂", FieldType.NUMBER, max = 3.0, section = "Gas"),
        Field("notes", "Notes", FieldType.LONG, section = "Notes"),
    )

    val SITE = listOf(
        Field("name", "Name", required = true),
        Field("country", "Country"),
        Field("region", "Region"),
        choice("site_type", "Type", listOf("Reef", "Wreck", "Wall", "Cave", "Muck", "Drift", "Pinnacle", "Other")),
        choice("water_body_type", "Water", listOf("Ocean", "Landlocked")),
        Field("typical_depth_m", "Typical depth (m)", FieldType.NUMBER, max = 350.0),
        Field("latitude", "Latitude (e.g. -26.8406)", FieldType.NUMBER, min = -90.0, max = 90.0),
        Field("longitude", "Longitude (e.g. 32.8942)", FieldType.NUMBER, min = -180.0, max = 180.0),
        Field("description", "Description", FieldType.LONG),
        Field("access_info", "Getting there", FieldType.LONG),
        Field("hazards", "Hazards", FieldType.LONG),
        Field("conditions_notes", "Conditions", FieldType.LONG),
        Field("notes", "Notes", FieldType.LONG),
    )

    val SPECIES = listOf(
        Field("common_name", "Common name", required = true),
        Field("scientific_name", "Scientific name"),
        choice("category", "Category", SPECIES_CATEGORIES),
        Field("family", "Family"),
        Field("aliases", "Other names (separate with ;)"),
        Field("is_group", "This is a group (e.g. Nudibranch)", FieldType.YES_NO),
        Field("description", "Description", FieldType.LONG),
        Field("identification_notes", "How to recognise it", FieldType.LONG),
        Field("similar_species", "Easily confused with", FieldType.LONG),
        Field("habitat", "Habitat"),
        Field("depth_range_min_m", "Shallowest (m)", FieldType.NUMBER),
        Field("depth_range_max_m", "Deepest (m)", FieldType.NUMBER),
        Field("geographic_distribution", "Where it lives", FieldType.LONG),
        Field("typical_encounter_info", "Typical encounter", FieldType.LONG),
        choice("conservation_status", "Conservation status", listOf("Least Concern", "Near Threatened", "Vulnerable", "Endangered",
            "Critically Endangered", "Extinct in the Wild", "Extinct", "Data Deficient", "Not Evaluated")),
        choice("difficulty", "How hard to find", listOf("Easy", "Moderate", "Difficult", "Very Difficult")),
        Field("notes", "Notes", FieldType.LONG),
    )

    val SIGHTING = listOf(
        Field("encounter_date", "Date", FieldType.DATE, required = true),
        Field("notes", "Notes", FieldType.LONG),
    )

    val BUCKET = listOf(
        Field("title", "What do you want to do?", required = true),
        Field("category", "Category", FieldType.CHOICE, listOf("Dive Site", "Wreck", "Country", "Certification", "Skill", "Experience", "Trip", "Other")),
        Field("priority", "Priority", FieldType.CHOICE, listOf("Someday", "Next Trip", "High")),
        Field("location_text", "Where"),
        Field("target_date", "Target date", FieldType.DATE),
        Field("notes", "Notes", FieldType.LONG),
    )

    val CERTIFICATION = listOf(
        Field("name", "Certification", required = true),
        choice("agency", "Agency", listOf("PADI", "SSI", "NAUI", "BSAC", "CMAS", "RAID", "SDI/TDI", "GUE", "Other")),
        Field("certification_number", "Number"),
        Field("instructor_name", "Instructor"),
        Field("issue_date", "Issued", FieldType.DATE),
        Field("expiry_date", "Expires", FieldType.DATE),
        Field("prerequisites", "Prerequisites", FieldType.LONG),
        Field("skills", "Skills learned", FieldType.LONG),
        Field("notes", "Notes", FieldType.LONG),
    )

    /** Planning details beyond the trip's basic form, in the website's order. */
    val TRIP_DETAILS = listOf(
        Field("travel_companions", "Travel companions", section = "Why this trip"),
        Field("trip_reason", "Why this trip?", FieldType.LONG, section = "Why this trip"),
        Field("dream_dive", "The dream dive", FieldType.LONG, section = "Why this trip"),
        Field("best_time_to_visit", "Best time to visit", section = "Why this trip"),
        Field("alternative_destination", "Alternative considered", section = "Why this trip"),
        Field("destination_selection_notes", "Why this one won", FieldType.LONG, section = "Why this trip"),
        Field("departure_airport", "Departure airport", section = "Travel"),
        Field("arrival_airport", "Arrival airport", section = "Travel"),
        Field("airline", "Airline", section = "Travel"),
        Field("flight_cost", "Flight cost", FieldType.MONEY, section = "Travel"),
        Field("luggage_allowance", "Luggage allowance", section = "Travel"),
        Field("dive_gear_allowance", "Dive gear allowance", section = "Travel"),
        Field("ground_transport_notes", "Ground transport", FieldType.LONG, section = "Travel"),
        Field("rental_vehicle_notes", "Rental vehicle", FieldType.LONG, section = "Travel"),
        Field("local_logistics_notes", "Local logistics", FieldType.LONG, section = "Travel"),
        Field("food_notes", "Food", FieldType.LONG, section = "Travel"),
        Field("bookings", "Bookings and references", FieldType.LONG, section = "Travel"),
        Field("required_certification", "Minimum certification", section = "Diver requirements"),
        Field("required_specialties", "Specialties needed", section = "Diver requirements"),
        Field("min_logged_dives_required", "Minimum logged dives", FieldType.WHOLE, section = "Diver requirements"),
        Field("recommended_logged_dives", "Recommended logged dives", FieldType.WHOLE, section = "Diver requirements"),
        Field("recent_diving_requirement", "Recent-diving requirement", section = "Diver requirements"),
        Field("experience_gaps", "Training needed before the trip", FieldType.LONG, section = "Diver requirements"),
        Field("dan_membership_active", "DAN membership active", FieldType.YES_NO, section = "DAN and insurance"),
        Field("dan_coverage_type", "DAN coverage type", section = "DAN and insurance"),
        Field("dan_coverage_expiry", "DAN coverage expires", FieldType.DATE, section = "DAN and insurance"),
        Field("travel_insurance_provider", "Travel insurer", section = "DAN and insurance"),
        Field("insurance_policy_number", "Policy number", section = "DAN and insurance"),
        Field("insurance_coverage_dates", "Coverage dates", section = "DAN and insurance"),
        Field("insurance_medical_coverage", "Covers medical", FieldType.YES_NO, section = "DAN and insurance"),
        Field("insurance_dive_coverage", "Covers diving", FieldType.YES_NO, section = "DAN and insurance"),
        Field("insurance_equipment_coverage", "Covers equipment", FieldType.YES_NO, section = "DAN and insurance"),
        Field("insurance_cancellation_coverage", "Covers cancellation", FieldType.YES_NO, section = "DAN and insurance"),
        Field("emergency_fund_amount", "Emergency fund", FieldType.MONEY, section = "Money and documents"),
        Field("backup_payment_method", "Backup payment method", section = "Money and documents"),
        Field("passport_valid", "Passport valid for this trip", FieldType.YES_NO, section = "Money and documents"),
        Field("passport_expiry", "Passport expires", FieldType.DATE, section = "Money and documents"),
        Field("passport_copies_stored", "Copies stored safely", FieldType.YES_NO, section = "Money and documents"),
        Field("visa_required", "Visa required", FieldType.YES_NO, section = "Money and documents"),
        Field("visa_type", "Visa type", section = "Money and documents"),
        Field("visa_status", "Visa status", section = "Money and documents"),
        Field("visa_deadline", "Visa deadline", FieldType.DATE, section = "Money and documents"),
        Field("best_dive_notes", "Best dive", FieldType.LONG, section = "After the trip"),
        Field("worst_challenge_notes", "Biggest challenge", FieldType.LONG, section = "After the trip"),
        Field("lessons_learned", "Lessons learned", FieldType.LONG, section = "After the trip"),
        Field("final_rating", "Rating (1–5)", FieldType.WHOLE, min = 1.0, max = 5.0, section = "After the trip"),
        Field("would_return", "Would return", FieldType.YES_NO, section = "After the trip"),
    )

    private fun rating(key: String, label: String) = Field(key, "$label (1–10)", FieldType.WHOLE, min = 1.0, max = 10.0)

    val RATINGS = listOf(
        rating("dive_quality_rating", "Dive quality"), rating("marine_life_rating", "Marine life"), rating("conditions_rating", "Conditions"),
        rating("travel_difficulty_rating", "Ease of travel"), rating("cost_rating", "Value for money"), rating("safety_rating", "Safety"),
        rating("accommodation_rating", "Accommodation"), rating("bucket_list_value_rating", "Bucket-list value"),
    )
    val DESTINATION = listOf(Field("name", "Destination", required = true)) + RATINGS +
        listOf(Field("best_time_to_visit", "Best time to visit"), Field("notes", "Notes", FieldType.LONG))

    val ACCOMMODATION = listOf(
        Field("name", "Name", required = true),
        Field("type", "Type", FieldType.CHOICE, listOf("Resort", "Self-catering", "Hotel")),
        Field("price", "Price", FieldType.MONEY),
        Field("distance_to_dive_sites", "Distance to the dive sites"),
        Field("dive_package_included", "Dive package included", FieldType.YES_NO),
        Field("kitchen_available", "Kitchen", FieldType.YES_NO),
        Field("breakfast_included", "Breakfast included", FieldType.YES_NO),
        Field("pros", "Pros", FieldType.LONG),
        Field("cons", "Cons", FieldType.LONG),
    )

    val CANDIDATE_SITE = listOf(
        Field("name", "Name", required = true, section = "The site"),
        Field("location_text", "Location", section = "The site"),
        Field("dive_type", "Dive type", section = "The site"),
        Field("max_depth_m", "Max depth (m)", FieldType.NUMBER, max = 350.0, section = "The site"),
        Field("avg_depth_m", "Average depth (m)", FieldType.NUMBER, max = 350.0, section = "The site"),
        Field("personal_interest_reason", "Why I want to dive it", FieldType.LONG, section = "The site"),
        Field("notes", "Notes", FieldType.LONG, section = "The site"),
        Field("signature_species", "Signature species", FieldType.LONG, section = "Marine life"),
        Field("rare_species", "Rare species", FieldType.LONG, section = "Marine life"),
        Field("seasonal_sightings", "Seasonal sightings", FieldType.LONG, section = "Marine life"),
        Field("personal_target_species", "My target species", FieldType.LONG, section = "Marine life"),
        Field("water_temp_c", "Water temperature (°C)", FieldType.NUMBER, min = -3.0, max = 45.0, section = "Conditions"),
        Field("visibility_m", "Visibility (m)", FieldType.NUMBER, max = 200.0, section = "Conditions"),
        Field("current_strength", "Current", section = "Conditions"),
        Field("surface_conditions", "Surface conditions", section = "Conditions"),
        Field("best_season", "Best season", section = "Conditions"),
        Field("difficulty_level", "Difficulty", section = "Requirements"),
        Field("min_certification", "Minimum certification", section = "Requirements"),
        Field("min_logged_dives", "Minimum logged dives", FieldType.WHOLE, section = "Requirements"),
        Field("special_training_required", "Special training", section = "Requirements"),
        Field("equipment_requirements", "Equipment needed", FieldType.LONG, section = "Requirements"),
        Field("site_history", "Site history", FieldType.LONG, section = "Background"),
        Field("interesting_facts", "Interesting facts", FieldType.LONG, section = "Background"),
        Field("marine_protected_area", "Marine protected area", FieldType.YES_NO, section = "Background"),
        Field("conservation_status", "Conservation status", section = "Background"),
        Field("threats_to_site", "Threats to the site", FieldType.LONG, section = "Background"),
        Field("conservation_projects", "Conservation projects", FieldType.LONG, section = "Background"),
        Field("vessel_name", "Vessel name", section = "Wrecks only"),
        Field("year_built", "Year built", FieldType.WHOLE, section = "Wrecks only"),
        Field("year_sunk", "Year sunk", FieldType.WHOLE, section = "Wrecks only"),
        Field("sinking_reason", "Why it sank", section = "Wrecks only"),
        Field("wreck_background", "Wreck background", FieldType.LONG, section = "Wrecks only"),
    )
}
