<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Expands Trip Planning to match the user-supplied 16-section planning
 * template. Reuses/extends what already exists rather than duplicating it:
 * - Costs already exist (trip_costs) -> gets a sibling `trip_budget_categories`
 *   for the "Planned" figure per category, so the template's Planned/Actual
 *   table is Planned (this table) vs Actual (SUM of trip_costs), not a new
 *   parallel money system.
 * - The planning checklist (trip_planning_items) already exists -> the
 *   Booking/Preparation/Final-Countdown timeline and Trip Goals sections of
 *   the template are new *default items* in TripService, not new schema.
 * - Diving-requirement/gear ownership checks against the account's real
 *   Certifications/Equipment stay computed at read time — only the
 *   trip-specific "what does THIS trip need" side is stored here.
 *
 * New singular fields go straight on `trips` (one value per trip, same as
 * the existing accommodation/transport/notes columns). Genuinely repeatable
 * "compare several candidates before picking one" concepts — destinations,
 * dive sites researched, accommodation options, gear items — get their own
 * small child tables, same shape as the existing trip_costs/trip_packing_items.
 */
final class ExpandTripPlanningTemplate extends AbstractMigration
{
    public function change(): void
    {
        $trips = $this->table('trips');
        $trips
            ->addColumn('country', 'string', ['limit' => 100, 'null' => true, 'after' => 'destination'])
            ->addColumn('region', 'string', ['limit' => 100, 'null' => true, 'after' => 'country'])
            ->addColumn('travel_companions', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('trip_reason', 'text', ['null' => true])
            ->addColumn('dream_dive', 'text', ['null' => true])
            ->addColumn('primary_quest', 'text', ['null' => true])
            ->addColumn('alternative_destination', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('destination_selection_notes', 'text', ['null' => true])
            ->addColumn('best_time_to_visit', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('departure_airport', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('arrival_airport', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('airline', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('flight_cost', 'decimal', ['precision' => 9, 'scale' => 2, 'null' => true])
            ->addColumn('luggage_allowance', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('dive_gear_allowance', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('ground_transport_notes', 'text', ['null' => true])
            ->addColumn('rental_vehicle_notes', 'text', ['null' => true])
            ->addColumn('local_logistics_notes', 'text', ['null' => true])
            ->addColumn('food_notes', 'text', ['null' => true])
            ->addColumn('required_certification', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('required_specialties', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('min_logged_dives_required', 'integer', ['null' => true])
            ->addColumn('recommended_logged_dives', 'integer', ['null' => true])
            ->addColumn('recent_diving_requirement', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('experience_gaps', 'text', ['null' => true])
            ->addColumn('dan_membership_active', 'boolean', ['null' => true])
            ->addColumn('dan_coverage_type', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('dan_coverage_expiry', 'date', ['null' => true])
            ->addColumn('travel_insurance_provider', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('insurance_policy_number', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('insurance_coverage_dates', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('insurance_medical_coverage', 'boolean', ['null' => true])
            ->addColumn('insurance_dive_coverage', 'boolean', ['null' => true])
            ->addColumn('insurance_equipment_coverage', 'boolean', ['null' => true])
            ->addColumn('insurance_cancellation_coverage', 'boolean', ['null' => true])
            ->addColumn('passport_valid', 'boolean', ['null' => true])
            ->addColumn('passport_expiry', 'date', ['null' => true])
            ->addColumn('passport_copies_stored', 'boolean', ['null' => true])
            ->addColumn('visa_required', 'boolean', ['null' => true])
            ->addColumn('visa_type', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('visa_status', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('visa_deadline', 'date', ['null' => true])
            ->addColumn('emergency_fund_amount', 'decimal', ['precision' => 9, 'scale' => 2, 'null' => true])
            ->addColumn('backup_payment_method', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('current_savings', 'decimal', ['precision' => 9, 'scale' => 2, 'null' => true])
            ->addColumn('best_dive_notes', 'text', ['null' => true])
            ->addColumn('worst_challenge_notes', 'text', ['null' => true])
            ->addColumn('lessons_learned', 'text', ['null' => true])
            ->update();

        // Destination Selection — compare several candidate destinations on
        // the template's 8 rating categories (1-10) before committing.
        $destinations = $this->table('trip_destination_options', ['id' => 'id', 'signed' => false]);
        $destinations
            ->addColumn('trip_id', 'integer', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 150])
            ->addColumn('dive_quality_rating', 'integer', ['null' => true])
            ->addColumn('marine_life_rating', 'integer', ['null' => true])
            ->addColumn('conditions_rating', 'integer', ['null' => true])
            ->addColumn('travel_difficulty_rating', 'integer', ['null' => true])
            ->addColumn('cost_rating', 'integer', ['null' => true])
            ->addColumn('safety_rating', 'integer', ['null' => true])
            ->addColumn('accommodation_rating', 'integer', ['null' => true])
            ->addColumn('bucket_list_value_rating', 'integer', ['null' => true])
            ->addColumn('best_time_to_visit', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('notes', 'text', ['null' => true])
            ->addColumn('is_selected', 'boolean', ['default' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['trip_id'])
            ->create();

        // Dive Site Research + Dive Site History (template sections 3 & 4
        // combined onto one row — a site's history is a property of the
        // site itself, not a separate concept).
        $sites = $this->table('trip_candidate_sites', ['id' => 'id', 'signed' => false]);
        $sites
            ->addColumn('trip_id', 'integer', ['signed' => false])
            ->addColumn('name', 'string', ['limit' => 150])
            ->addColumn('location_text', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('max_depth_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('avg_depth_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('dive_type', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('signature_species', 'text', ['null' => true])
            ->addColumn('rare_species', 'text', ['null' => true])
            ->addColumn('seasonal_sightings', 'text', ['null' => true])
            ->addColumn('personal_target_species', 'text', ['null' => true])
            ->addColumn('water_temp_c', 'decimal', ['precision' => 4, 'scale' => 1, 'null' => true])
            ->addColumn('visibility_m', 'decimal', ['precision' => 5, 'scale' => 1, 'null' => true])
            ->addColumn('current_strength', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('surface_conditions', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('difficulty_level', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('best_season', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('min_certification', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('min_logged_dives', 'integer', ['null' => true])
            ->addColumn('special_training_required', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('equipment_requirements', 'text', ['null' => true])
            ->addColumn('site_history', 'text', ['null' => true])
            ->addColumn('vessel_name', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('year_built', 'integer', ['null' => true])
            ->addColumn('year_sunk', 'integer', ['null' => true])
            ->addColumn('sinking_reason', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('wreck_background', 'text', ['null' => true])
            ->addColumn('interesting_facts', 'text', ['null' => true])
            ->addColumn('conservation_status', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('marine_protected_area', 'boolean', ['null' => true])
            ->addColumn('threats_to_site', 'text', ['null' => true])
            ->addColumn('conservation_projects', 'text', ['null' => true])
            ->addColumn('personal_interest_reason', 'text', ['null' => true])
            ->addColumn('linked_dive_site_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('is_selected', 'boolean', ['default' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('linked_dive_site_id', 'dive_sites', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['trip_id'])
            ->create();

        // Accommodation Planning — compare Resort/Self-catering/Hotel options.
        $accommodation = $this->table('trip_accommodation_options', ['id' => 'id', 'signed' => false]);
        $accommodation
            ->addColumn('trip_id', 'integer', ['signed' => false])
            ->addColumn('type', 'string', ['limit' => 20])
            ->addColumn('name', 'string', ['limit' => 150])
            ->addColumn('price', 'decimal', ['precision' => 9, 'scale' => 2, 'null' => true])
            ->addColumn('dive_package_included', 'boolean', ['null' => true])
            ->addColumn('kitchen_available', 'boolean', ['null' => true])
            ->addColumn('breakfast_included', 'boolean', ['null' => true])
            ->addColumn('distance_to_dive_sites', 'string', ['limit' => 150, 'null' => true])
            ->addColumn('pros', 'text', ['null' => true])
            ->addColumn('cons', 'text', ['null' => true])
            ->addColumn('is_selected', 'boolean', ['default' => false])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['trip_id'])
            ->create();

        // Gear Requirements — Owned / Rent / Purchase-before-trip status per
        // item, optionally linked to a real Equipment record the account owns.
        $gear = $this->table('trip_gear_items', ['id' => 'id', 'signed' => false]);
        $gear
            ->addColumn('trip_id', 'integer', ['signed' => false])
            ->addColumn('item_name', 'string', ['limit' => 150])
            ->addColumn('status', 'string', ['limit' => 20, 'default' => 'owned'])
            ->addColumn('linked_equipment_id', 'integer', ['signed' => false, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('linked_equipment_id', 'equipment', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addIndex(['trip_id'])
            ->create();

        // Budget & Savings Plan — the "Planned" column of the template's
        // Planned/Actual table. "Actual" is SUM(trip_costs.amount) per
        // category, computed at read time — not duplicated here.
        $budget = $this->table('trip_budget_categories', ['id' => 'id', 'signed' => false]);
        $budget
            ->addColumn('trip_id', 'integer', ['signed' => false])
            ->addColumn('category', 'string', ['limit' => 30])
            ->addColumn('planned_amount', 'decimal', ['precision' => 9, 'scale' => 2])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('trip_id', 'trips', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['trip_id', 'category'], ['unique' => true])
            ->create();
    }
}
