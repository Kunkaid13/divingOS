<?php

declare(strict_types=1);

namespace DivingOS\Modules\Trips;

use DivingOS\Core\Database\Connection;

/**
 * Imports a filled-in trip planning template (plain text / Markdown, see
 * imports/trip-planning-template.md) into a new or existing trip. Text is
 * parsed into a staged JSON file for review first, like the other imports;
 * commit() then writes through the normal trip services.
 */
final class TripImportService
{
    public const MAX_BYTES = 1024 * 1024;

    private const TRIP_KEYS = [
        'trip_name' => 'name', 'name' => 'name', 'trip' => 'name', 'title' => 'name',
        'status' => 'status',
        'start_date' => 'start_date', 'start' => 'start_date', 'from' => 'start_date', 'departure_date' => 'start_date',
        'end_date' => 'end_date', 'end' => 'end_date', 'to' => 'end_date', 'return_date' => 'end_date',
        'destination' => 'destination', 'region' => 'region', 'country' => 'country',
        'travel_companions' => 'travel_companions', 'companions' => 'travel_companions', 'travelling_with' => 'travel_companions',
        'dive_operator' => 'dive_operator', 'operator' => 'dive_operator', 'dive_centre' => 'dive_operator', 'dive_center' => 'dive_operator',
        'why_this_trip' => 'trip_reason', 'trip_reason' => 'trip_reason', 'reason' => 'trip_reason', 'why' => 'trip_reason',
        'dream_dive' => 'dream_dive', 'primary_quest' => 'primary_quest', 'main_goal' => 'primary_quest', 'notes' => 'notes',
        'alternative_destination' => 'alternative_destination', 'best_time_to_visit' => 'best_time_to_visit', 'best_time' => 'best_time_to_visit',
        'destination_selection_notes' => 'destination_selection_notes', 'selection_notes' => 'destination_selection_notes',
        'departure_airport' => 'departure_airport', 'arrival_airport' => 'arrival_airport', 'airline' => 'airline',
        'flight_cost' => 'flight_cost', 'flights' => 'flight_cost',
        'luggage_allowance' => 'luggage_allowance', 'dive_gear_allowance' => 'dive_gear_allowance',
        'accommodation' => 'accommodation', 'transport' => 'transport', 'transport_summary' => 'transport',
        'ground_transport' => 'ground_transport_notes', 'ground_transport_notes' => 'ground_transport_notes',
        'rental_vehicle' => 'rental_vehicle_notes', 'rental_vehicle_notes' => 'rental_vehicle_notes', 'car_hire' => 'rental_vehicle_notes',
        'local_logistics' => 'local_logistics_notes', 'local_logistics_notes' => 'local_logistics_notes',
        'food' => 'food_notes', 'food_notes' => 'food_notes',
        'bookings' => 'bookings', 'bookings_and_reference_numbers' => 'bookings',
        'contacts' => 'contacts', 'contacts_operator_accommodation_emergency' => 'contacts',
        'required_certification' => 'required_certification', 'required_specialties' => 'required_specialties',
        'minimum_logged_dives_required' => 'min_logged_dives_required', 'min_logged_dives_required' => 'min_logged_dives_required', 'minimum_logged_dives' => 'min_logged_dives_required',
        'recommended_logged_dives' => 'recommended_logged_dives', 'recent_diving_requirement' => 'recent_diving_requirement',
        'experience_gaps' => 'experience_gaps', 'experience_gaps_to_close_before_the_trip' => 'experience_gaps',
        'dan_membership_active' => 'dan_membership_active', 'dan_member' => 'dan_membership_active',
        'dan_coverage_type' => 'dan_coverage_type', 'dan_coverage_expiry' => 'dan_coverage_expiry',
        'travel_insurance_provider' => 'travel_insurance_provider', 'insurance_provider' => 'travel_insurance_provider',
        'policy_number' => 'insurance_policy_number', 'insurance_policy_number' => 'insurance_policy_number',
        'coverage_dates' => 'insurance_coverage_dates', 'insurance_coverage_dates' => 'insurance_coverage_dates',
        'covers_medical' => 'insurance_medical_coverage', 'covers_diving' => 'insurance_dive_coverage',
        'covers_equipment' => 'insurance_equipment_coverage', 'covers_cancellation' => 'insurance_cancellation_coverage',
        'passport_valid' => 'passport_valid', 'passport_expiry' => 'passport_expiry', 'passport_copies_stored' => 'passport_copies_stored',
        'visa_required' => 'visa_required', 'visa_type' => 'visa_type', 'visa_status' => 'visa_status', 'visa_deadline' => 'visa_deadline',
        'emergency_fund' => 'emergency_fund_amount', 'emergency_fund_amount' => 'emergency_fund_amount',
        'backup_payment_method' => 'backup_payment_method',
        'saved_so_far' => 'current_savings', 'current_savings' => 'current_savings', 'savings' => 'current_savings',
        'best_dive' => 'best_dive_notes', 'biggest_challenge' => 'worst_challenge_notes', 'lessons_learned' => 'lessons_learned',
        'rating' => 'final_rating', 'final_rating' => 'final_rating', 'would_return' => 'would_return',
    ];

    private const DESTINATION_KEYS = [
        'name' => 'name', 'destination' => 'name',
        'dive_quality' => 'dive_quality_rating', 'marine_life' => 'marine_life_rating', 'conditions' => 'conditions_rating',
        'travel_difficulty' => 'travel_difficulty_rating', 'cost' => 'cost_rating', 'safety' => 'safety_rating',
        'accommodation' => 'accommodation_rating', 'bucket_list_value' => 'bucket_list_value_rating', 'bucket_list' => 'bucket_list_value_rating',
        'best_time_to_visit' => 'best_time_to_visit', 'best_time' => 'best_time_to_visit', 'notes' => 'notes',
        'chosen' => 'is_selected', 'selected' => 'is_selected',
    ];

    private const SITE_KEYS = [
        'name' => 'name', 'site' => 'name', 'location' => 'location_text', 'dive_type' => 'dive_type', 'type' => 'dive_type',
        'max_depth' => 'max_depth_m', 'maximum_depth' => 'max_depth_m', 'average_depth' => 'avg_depth_m', 'avg_depth' => 'avg_depth_m',
        'difficulty' => 'difficulty_level', 'difficulty_level' => 'difficulty_level',
        'minimum_certification' => 'min_certification', 'min_certification' => 'min_certification', 'certification' => 'min_certification',
        'minimum_logged_dives' => 'min_logged_dives', 'min_logged_dives' => 'min_logged_dives',
        'special_training_required' => 'special_training_required', 'equipment_requirements' => 'equipment_requirements',
        'best_season' => 'best_season', 'water_temperature' => 'water_temp_c', 'water_temp' => 'water_temp_c', 'visibility' => 'visibility_m',
        'current_strength' => 'current_strength', 'current' => 'current_strength', 'surface_conditions' => 'surface_conditions',
        'signature_species' => 'signature_species', 'rare_species' => 'rare_species', 'seasonal_sightings' => 'seasonal_sightings',
        'my_target_species' => 'personal_target_species', 'target_species' => 'personal_target_species',
        'why_i_want_to_dive_it' => 'personal_interest_reason', 'why' => 'personal_interest_reason',
        'site_history' => 'site_history', 'history' => 'site_history', 'interesting_facts' => 'interesting_facts',
        'marine_protected_area' => 'marine_protected_area', 'mpa' => 'marine_protected_area', 'conservation_status' => 'conservation_status',
        'threats_to_the_site' => 'threats_to_site', 'threats' => 'threats_to_site', 'conservation_projects' => 'conservation_projects',
        'on_the_plan' => 'is_selected', 'chosen' => 'is_selected', 'selected' => 'is_selected',
        'vessel_name' => 'vessel_name', 'year_built' => 'year_built', 'year_sunk' => 'year_sunk',
        'why_it_sank' => 'sinking_reason', 'sinking_reason' => 'sinking_reason', 'wreck_background' => 'wreck_background',
    ];

    private const ACCOMMODATION_KEYS = [
        'name' => 'name', 'type' => 'type', 'price' => 'price', 'cost' => 'price',
        'dive_package_included' => 'dive_package_included', 'dive_package' => 'dive_package_included',
        'kitchen' => 'kitchen_available', 'kitchen_available' => 'kitchen_available', 'breakfast_included' => 'breakfast_included', 'breakfast' => 'breakfast_included',
        'distance_to_dive_sites' => 'distance_to_dive_sites', 'distance' => 'distance_to_dive_sites',
        'pros' => 'pros', 'cons' => 'cons', 'chosen' => 'is_selected', 'selected' => 'is_selected',
    ];

    private const BOOL_FIELDS = [
        'dan_membership_active', 'insurance_medical_coverage', 'insurance_dive_coverage', 'insurance_equipment_coverage',
        'insurance_cancellation_coverage', 'passport_valid', 'passport_copies_stored', 'visa_required', 'would_return',
        'is_selected', 'marine_protected_area', 'dive_package_included', 'kitchen_available', 'breakfast_included',
    ];
    /** varchar limits per part, and the text field that receives anything longer. */
    private const LIMITS = [
        'trip' => ['overflow' => 'notes', 'name' => 150, 'destination' => 150, 'country' => 100, 'region' => 100, 'dive_operator' => 150,
            'travel_companions' => 255, 'alternative_destination' => 150, 'best_time_to_visit' => 100, 'departure_airport' => 100,
            'arrival_airport' => 100, 'airline' => 100, 'luggage_allowance' => 150, 'dive_gear_allowance' => 150,
            'required_certification' => 100, 'required_specialties' => 255, 'recent_diving_requirement' => 150, 'dan_coverage_type' => 100,
            'travel_insurance_provider' => 150, 'insurance_policy_number' => 100, 'insurance_coverage_dates' => 150, 'visa_type' => 100,
            'visa_status' => 100, 'backup_payment_method' => 150],
        'sites' => ['overflow' => 'interesting_facts', 'name' => 150, 'location_text' => 150, 'dive_type' => 100, 'current_strength' => 100,
            'surface_conditions' => 150, 'difficulty_level' => 50, 'best_season' => 100, 'min_certification' => 100,
            'special_training_required' => 150, 'vessel_name' => 150, 'sinking_reason' => 255, 'conservation_status' => 100],
        'accommodation' => ['overflow' => 'pros', 'name' => 150, 'distance_to_dive_sites' => 150],
        'destinations' => ['overflow' => 'notes', 'name' => 150, 'best_time_to_visit' => 100],
    ];

    private const MONEY_FIELDS = ['flight_cost', 'emergency_fund_amount', 'current_savings', 'price'];
    private const DATE_FIELDS = ['start_date', 'end_date', 'dan_coverage_expiry', 'passport_expiry', 'visa_deadline'];
    private const INT_FIELDS = ['min_logged_dives_required', 'recommended_logged_dives', 'final_rating', 'min_logged_dives', 'year_built', 'year_sunk'];
    private const DECIMAL_FIELDS = ['max_depth_m', 'avg_depth_m', 'water_temp_c', 'visibility_m'];

    public static function templateText(): string
    {
        return (string) file_get_contents(__DIR__ . '/trip-planning-template.md');
    }

    // --- parsing -----------------------------------------------------------

    /**
     * @return array{trip: array<string, mixed>, destinations: array, sites: array, accommodation: array,
     *               budget: array<string, float>, costs: array, gear: array, packing: string[], checklist: array, warnings: string[]}
     */
    public static function parse(string $text): array
    {
        $out = ['trip' => [], 'destinations' => [], 'sites' => [], 'accommodation' => [], 'budget' => [], 'costs' => [],
                'gear' => [], 'packing' => [], 'checklist' => [], 'warnings' => [], 'extra_notes' => []];

        $section = 'trip';
        $block = null;          // index into $out[$section] for block sections
        $lastRef = null;        // [&array, key] for multi-line continuation
        $table = null;          // current table header (normalised keys)
        $lines = preg_split('/\r\n|\r|\n/', (string) preg_replace('/^\xEF\xBB\xBF/', '', $text)) ?: [];

        $blockSections = ['destinations' => self::DESTINATION_KEYS, 'sites' => self::SITE_KEYS, 'accommodation' => self::ACCOMMODATION_KEYS];

        foreach ($lines as $line) {
            $trim = trim($line);
            if ($trim === '' || preg_match('/^(-{3,}|_{3,}|\*{3,})$/', $trim)) {
                $table = null;
                continue;
            }

            // Headings switch section (##) or start a block (###).
            if (preg_match('/^(#{1,6})\s*(.+?)\s*#*$/', $trim, $m)) {
                $table = null;
                $lastRef = null;
                $title = self::clean($m[2]);
                if (strlen($m[1]) <= 2) {
                    $section = self::sectionFor($title, $section);
                    $block = null;
                } elseif (isset($blockSections[$section])) {
                    $out[$section][] = [];
                    $block = array_key_last($out[$section]);
                    // "### Site 1 — Doodles Reef" / "### Doodles Reef": use the heading as the name.
                    $label = preg_replace('/^(option|site|dive site|accommodation|destination)\s*\d*\s*[:\-–—]?\s*/i', '', $title);
                    if ($label !== '' && !preg_match('/^\d+$/', $label)) {
                        $out[$section][$block]['name'] = $label;
                    }
                }
                continue;
            }

            // Tables.
            if (str_starts_with($trim, '|')) {
                $cells = array_map(static fn ($c) => self::clean($c), explode('|', trim($trim, '|')));
                if (preg_match('/^[\s|:\-]+$/', $trim)) {
                    continue; // separator row
                }
                if ($table === null) {
                    $table = array_map([self::class, 'key'], $cells);
                    continue;
                }
                $row = [];
                foreach ($table as $i => $k) {
                    $row[$k] = trim($cells[$i] ?? '');
                }
                self::tableRow($out, $section, $row);
                continue;
            }
            $table = null;

            // Indented lines under a field continue its value ("Notes:" followed by lines or sub-bullets).
            if ($lastRef !== null && preg_match('/^\s{2,}\S/', $line)) {
                $piece = preg_match('/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/u', $line, $sub) ? '• ' . self::clean($sub[1]) : self::clean($trim);
                [$sec, $idx, $field] = $lastRef;
                if ($idx === null) {
                    $out['trip'][$field] = ltrim(($out['trip'][$field] ?? '') . "\n" . $piece);
                } else {
                    $out[$sec][$idx][$field] = ltrim(($out[$sec][$idx][$field] ?? '') . "\n" . $piece);
                }
                continue;
            }

            $bullet = preg_match('/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/u', $line, $bm) ? trim($bm[1]) : null;
            $content = $bullet ?? $trim;

            // "Key: value"
            if (preg_match('/^\**\s*([^:|]{1,70}?)\s*\**\s*:\s*(.*)$/u', $content, $kv) && !preg_match('#^https?$#i', trim($kv[1]))) {
                $key = self::key($kv[1]);
                $value = self::stripHint(self::clean($kv[2]));

                if (isset($blockSections[$section])) {
                    $map = $blockSections[$section];
                    if (isset($map[$key]) && !($block === null && $map[$key] !== 'name' && isset(self::TRIP_KEYS[$key]))) {
                        $field = $map[$key];
                        if ($block === null || ($field === 'name' && ($out[$section][$block]['name'] ?? '') !== '' && $value !== '')) {
                            $out[$section][] = [];
                            $block = array_key_last($out[$section]);
                        }
                        if ($value !== '') {
                            $out[$section][$block][$field] = $value;
                        }
                        $lastRef = [$section, $block, $field];
                        continue;
                    }
                }
                if ($section === 'budget' && ($category = self::costCategory($kv[1])) !== null) {
                    if (($amount = self::money($value)) !== null) {
                        $out['budget'][$category] = $amount;
                    }
                    continue;
                }
                if (isset(self::TRIP_KEYS[$key]) && !in_array($section, ['gear', 'packing', 'checklist'], true)) {
                    if ($value !== '') {
                        $out['trip'][self::TRIP_KEYS[$key]] = $value;
                    }
                    $lastRef = ['trip', null, self::TRIP_KEYS[$key]];
                    continue;
                }
                if (!in_array($section, ['packing', 'checklist', 'gear'], true)) {
                    $label = trim(self::clean($kv[1]));
                    if ($value === '' && preg_match('/^(wreck sites only|spending already done)/i', $label)) {
                        $lastRef = null; // template labels
                        continue;
                    }
                    // Anything else the template doesn't have a field for is kept in the trip notes.
                    $out['trip']['notes'] = ltrim(($out['trip']['notes'] ?? '') . "\n" . $label . ':' . ($value !== '' ? ' ' . $value : ''));
                    $out['extra_notes'][] = $label;
                    $lastRef = ['trip', null, 'notes'];
                    continue;
                }
                if ($value === '') {
                    $lastRef = null;
                    continue;
                }
            }

            // Plain bullets.
            if ($bullet !== null && $bullet !== '') {
                if ($section === 'packing') {
                    $out['packing'][] = self::clean($bullet);
                    continue;
                }
                if ($section === 'gear') {
                    $out['gear'][] = ['item_name' => self::clean($bullet), 'status' => 'owned'];
                    continue;
                }
                if ($section === 'checklist') {
                    $out['checklist'][] = ['section' => null, 'item_text' => self::clean($bullet)];
                    continue;
                }
            }

            // Continuation of the previous value: indented lines or bullets under a field.
            if ($lastRef !== null && ($bullet !== null || preg_match('/^\s+\S/', $line))) {
                [$sec, $idx, $field] = $lastRef;
                $target = $idx === null ? ($out['trip'][$field] ?? '') : ($out[$sec][$idx][$field] ?? '');
                $joined = ltrim($target . "\n" . ($bullet !== null ? '• ' . self::clean($bullet) : self::clean($trim)));
                if ($idx === null) {
                    $out['trip'][$field] = $joined;
                } else {
                    $out[$sec][$idx][$field] = $joined;
                }
            }
        }

        return self::normalise($out);
    }

    private static function sectionFor(string $title, string $current): string
    {
        $t = strtolower($title);
        return match (true) {
            str_contains($t, 'packing') => 'packing',
            str_contains($t, 'checklist') => 'checklist',
            str_contains($t, 'budget') || str_contains($t, 'spending') || str_contains($t, 'costs') => 'budget',
            str_contains($t, 'gear') || str_contains($t, 'equipment') => 'gear',
            str_contains($t, 'accommodation') || str_contains($t, 'where to stay') => 'accommodation',
            str_contains($t, 'choosing') || str_contains($t, 'destination option') || str_contains($t, 'compare') => 'destinations',
            str_contains($t, 'site') => 'sites',
            default => 'trip',
        };
    }

    private static function tableRow(array &$out, string $section, array $row): void
    {
        $first = (string) reset($row);
        $category = $row['category'] ?? null;

        if (isset($row['amount']) || isset($row['description'])) {
            if (($amount = self::money($row['amount'] ?? '')) !== null && $amount > 0) {
                $out['costs'][] = [
                    'category' => self::costCategory((string) $category) ?? 'Other',
                    'description' => $row['description'] ?? null,
                    'amount' => $amount,
                    'cost_date' => self::date($row['date'] ?? '') ,
                ];
            }
            return;
        }
        if (isset($row['planned']) || ($section === 'budget' && $category !== null)) {
            $cat = self::costCategory((string) ($category ?? $first));
            if ($cat !== null && ($amount = self::money($row['planned'] ?? '')) !== null) {
                $out['budget'][$cat] = $amount;
            }
            return;
        }
        if ($section === 'gear' || isset($row['status'])) {
            $name = $row['item'] ?? $row['name'] ?? $first;
            if ($name !== '') {
                $out['gear'][] = ['item_name' => $name, 'status' => self::gearStatus($row['status'] ?? '')];
            }
            return;
        }
        if ($section === 'checklist' || isset($row['section'])) {
            $text = $row['item'] ?? $row['step'] ?? '';
            if ($text !== '') {
                $out['checklist'][] = ['section' => self::planningSection($row['section'] ?? ''), 'item_text' => $text];
            }
            return;
        }
        if ($section === 'packing' && $first !== '') {
            $out['packing'][] = $first;
        }
    }

    /** Converts raw strings to typed values and collects warnings. */
    private static function normalise(array $out): array
    {
        $out['trip'] = self::fit(self::typed($out['trip'], $out['warnings'], 'notes'), 'trip');
        foreach (['destinations', 'sites', 'accommodation'] as $section) {
            $rows = [];
            foreach ($out[$section] as $row) {
                if (trim((string) ($row['name'] ?? '')) === '') {
                    // Blank template blocks (only "Chosen: no" and the like) are skipped quietly.
                    if (array_filter($row, static fn ($v) => !in_array(strtolower(trim((string) $v)), ['', 'no', 'false', '0', '-'], true))) {
                        $out['warnings'][] = ['destinations' => 'A destination option', 'sites' => 'A dive site', 'accommodation' => 'An accommodation option'][$section] . ' without a name was skipped';
                    }
                    continue;
                }
                $typed = self::fit(self::typed($row, $out['warnings'], self::LIMITS[$section]['overflow']), $section);
                if ($section === 'destinations') {
                    foreach (TripDestinationService::RATING_FIELDS as $field) {
                        if (isset($typed[$field])) {
                            $typed[$field] = max(1, min(10, (int) self::number((string) $typed[$field])));
                        }
                    }
                }
                if ($section === 'accommodation' && isset($typed['type'])) {
                    $typed['type'] = self::accommodationType((string) $typed['type']);
                }
                $rows[] = $typed;
            }
            $out[$section] = $rows;
        }

        if (isset($out['trip']['status'])) {
            $status = ucfirst(strtolower((string) $out['trip']['status']));
            $out['trip']['status'] = in_array($status, TripService::STATUSES, true) ? $status : 'Planning';
        }
        if (isset($out['trip']['final_rating'])) {
            $out['trip']['final_rating'] = max(1, min(5, (int) $out['trip']['final_rating']));
        }
        $out['packing'] = array_values(array_unique(array_filter(array_map('trim', $out['packing']))));
        if ($out['extra_notes'] !== []) {
            $out['warnings'][] = 'Kept in the trip notes: ' . implode(', ', array_slice(array_unique($out['extra_notes']), 0, 8)) . (count(array_unique($out['extra_notes'])) > 8 ? ' and ' . (count(array_unique($out['extra_notes'])) - 8) . ' more' : '');
        }
        unset($out['extra_notes']);
        $out['warnings'] = array_values(array_unique($out['warnings']));

        return $out;
    }

    /** Shortens values to their column size; the full text is kept in the part's long text field. */
    private static function fit(array $row, string $part): array
    {
        $limits = self::LIMITS[$part];
        $overflow = $limits['overflow'];
        foreach ($row as $field => $value) {
            if (!is_string($value) || !isset($limits[$field]) || $field === 'overflow' || mb_strlen($value) <= $limits[$field]) {
                continue;
            }
            $cut = mb_substr($value, 0, $limits[$field] - 1);
            $cut = (mb_strrpos($cut, ' ') > $limits[$field] * 0.6 ? mb_substr($cut, 0, (int) mb_strrpos($cut, ' ')) : $cut);
            $row[$field] = rtrim($cut, ' ,;.') . '…';
            $row[$overflow] = ltrim(($row[$overflow] ?? '') . "\n" . self::label($field) . ': ' . $value);
        }

        return $row;
    }

    private static function label(string $field): string
    {
        $names = ['difficulty_level' => 'Difficulty', 'min_certification' => 'Minimum certification', 'location_text' => 'Location',
            'min_logged_dives' => 'Minimum logged dives', 'min_logged_dives_required' => 'Minimum logged dives',
            'recommended_logged_dives' => 'Recommended logged dives', 'distance_to_dive_sites' => 'Distance to dive sites'];

        return $names[$field] ?? ucfirst(str_replace('_', ' ', preg_replace('/_(notes|m|c)$/', '', $field) ?? $field));
    }

    private static function typed(array $row, array &$warnings, string $overflowField = 'notes'): array
    {
        $overflowText = [];
        foreach ($row as $field => $value) {
            $value = trim((string) $value);
            if ($value === '' || in_array(strtolower($value), ['-', '—', 'n/a', 'na', 'tbc', 'tbd', 'r', 'none'], true)) {
                unset($row[$field]);
                continue;
            }
            if (in_array($field, self::BOOL_FIELDS, true)) {
                $row[$field] = self::bool($value);
            } elseif (in_array($field, self::MONEY_FIELDS, true)) {
                $row[$field] = self::money($value);
            } elseif (in_array($field, self::DATE_FIELDS, true)) {
                $date = self::date($value);
                if ($date === null) {
                    $warnings[] = 'Couldn\'t read the date "' . $value . '"';
                }
                $row[$field] = $date;
            } elseif (in_array($field, self::INT_FIELDS, true)) {
                $number = self::number($value);
                $row[$field] = $number === null ? null : (int) $number;
                if ($number === null || !preg_match('/^\D{0,3}\d+\D{0,6}$/u', $value)) {
                    $overflowText[] = self::label($field) . ': ' . $value; // "Confirm with operator" etc.
                }
            } elseif (in_array($field, self::DECIMAL_FIELDS, true)) {
                $row[$field] = self::number($value);
            } else {
                $row[$field] = $value;
            }
            if ($row[$field] === null) {
                unset($row[$field]);
            }
        }
        if ($overflowText !== []) {
            $target = $overflowField;
            $row[$target] = ltrim(($row[$target] ?? '') . "\n" . implode("\n", $overflowText));
        }

        return $row;
    }

    // --- value helpers -------------------------------------------------------

    private static function key(string $label): string
    {
        $k = strtolower(self::clean($label));
        $k = preg_replace('/\([^)]*\)/', '', $k) ?? $k;
        $k = preg_replace('/[^a-z0-9]+/', '_', $k) ?? $k;

        return trim($k, '_');
    }

    /** Drops Markdown emphasis and link syntax. */
    private static function clean(string $value): string
    {
        $value = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $value) ?? $value;
        $value = str_replace(['**', '__', '`'], '', $value);

        return trim($value, " \t*_");
    }

    /** "Planning   (Planning / Confirmed …)" → "Planning": the template's hints sit after two or more spaces. */
    private static function stripHint(string $value): string
    {
        if (preg_match('/^\([^)]*\)$/', trim($value))) {
            return ''; // only the hint, nothing filled in
        }

        return trim(preg_replace('/\s{2,}\([^)]*\)\s*$/', '', $value) ?? $value);
    }

    private static function bool(string $value): bool
    {
        return in_array(strtolower(trim($value, " .!")), ['yes', 'y', 'true', '1', 'x', '✓', '✔', 'done', 'active', 'valid', 'required', 'included'], true);
    }

    private static function number(string $value): ?float
    {
        return preg_match('/-?\d+(?:[.,]\d+)?/', $value, $m) ? (float) str_replace(',', '.', $m[0]) : null;
    }

    /** "R 6 819,79", "R6,819.79", "ZAR 12000", "6819" → float. */
    public static function money(string $value): ?float
    {
        $digits = preg_replace('/[^\d.,]/', '', $value) ?? '';
        if ($digits === '' || !preg_match('/\d/', $digits)) {
            return null;
        }
        $lastComma = strrpos($digits, ',');
        $lastDot = strrpos($digits, '.');
        if ($lastComma !== false && $lastDot !== false) {
            $decimal = $lastComma > $lastDot ? ',' : '.';
        } elseif ($lastComma !== false) {
            $decimal = strlen($digits) - $lastComma - 1 === 2 ? ',' : null;
        } elseif ($lastDot !== false) {
            $decimal = strlen($digits) - $lastDot - 1 === 3 && substr_count($digits, '.') >= 1 && strlen($digits) > 4 ? null : '.';
        } else {
            $decimal = null;
        }
        if ($decimal === null) {
            return (float) str_replace([',', '.'], '', $digits);
        }
        $thousands = $decimal === ',' ? '.' : ',';
        $clean = str_replace($thousands, '', $digits);

        return (float) str_replace(',', '.', $clean);
    }

    public static function date(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        foreach (['Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'j F Y', 'j M Y', 'F j, Y', 'M j, Y', 'j F, Y'] as $format) {
            $d = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($d !== false && $d->format($format) === $value) {
                return $d->format('Y-m-d');
            }
        }
        $ts = strtotime($value);

        return $ts !== false && preg_match('/\d{4}/', $value) ? date('Y-m-d', $ts) : null;
    }

    private static function costCategory(string $value): ?string
    {
        $v = strtolower(trim(self::clean($value)));
        foreach (TripService::COST_CATEGORIES as $category) {
            if ($v === strtolower($category)) {
                return $category;
            }
        }
        $synonyms = [
            'flight' => 'Flights', 'airfare' => 'Flights', 'accommodation' => 'Accommodation', 'lodging' => 'Accommodation', 'hotel' => 'Accommodation',
            'dive' => 'Diving', 'dives' => 'Diving', 'dive package' => 'Diving', 'rental' => 'Equipment Rental', 'gear rental' => 'Equipment Rental',
            'equipment' => 'Equipment Rental', 'car hire' => 'Transport', 'transfers' => 'Transport', 'fuel' => 'Transport', 'meals' => 'Food',
            'insurance' => 'Travel Insurance', 'dan' => 'DAN Coverage', 'visa' => 'Passport/Visa', 'passport' => 'Passport/Visa',
            'emergency' => 'Emergency Fund', 'spending' => 'Spending Money', 'pocket money' => 'Spending Money',
        ];

        return $synonyms[$v] ?? null;
    }

    private static function gearStatus(string $value): string
    {
        $v = strtolower(trim($value));
        return match (true) {
            str_contains($v, 'rent') || str_contains($v, 'hire') => 'rent',
            str_contains($v, 'buy') || str_contains($v, 'purchase') => 'purchase',
            default => 'owned',
        };
    }

    private static function accommodationType(string $value): string
    {
        $v = strtolower($value);
        return match (true) {
            str_contains($v, 'self') || str_contains($v, 'cater') || str_contains($v, 'chalet') || str_contains($v, 'cottage') => 'Self-catering',
            str_contains($v, 'hotel') || str_contains($v, 'lodge') || str_contains($v, 'guest') || str_contains($v, 'b&b') => 'Hotel',
            default => 'Resort',
        };
    }

    private static function planningSection(string $value): string
    {
        $v = strtolower(trim($value));
        foreach (TripService::PLANNING_SECTIONS as $section) {
            if ($v !== '' && (strtolower($section) === $v || str_contains(strtolower($section), $v))) {
                return $section;
            }
        }

        return 'Destination & Goals';
    }

    // --- staging -------------------------------------------------------------

    public static function stage(int $accountId, string $filename, string $text): string
    {
        if (strlen($text) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('That text is larger than 1 MB.');
        }
        $parsed = self::parse($text);
        $found = count($parsed['trip']) + count($parsed['destinations']) + count($parsed['sites']) + count($parsed['accommodation'])
            + count($parsed['budget']) + count($parsed['costs']) + count($parsed['gear']) + count($parsed['packing']) + count($parsed['checklist']);
        if ($found === 0) {
            throw new \InvalidArgumentException('Nothing from the trip planning template was found. Use "Field: value" lines under the template\'s headings.');
        }

        self::cleanupOldStages();
        $token = bin2hex(random_bytes(12));
        if (!is_dir(self::stageDir())) {
            mkdir(self::stageDir(), 0775, true);
        }
        file_put_contents(self::stagePath($token), json_encode(['account_id' => $accountId, 'filename' => $filename, 'data' => $parsed], JSON_THROW_ON_ERROR));

        return $token;
    }

    /** @return array{filename: string, data: array}|null with gear items annotated with matching equipment */
    public static function preview(string $token, int $accountId): ?array
    {
        $stage = self::load($token, $accountId);
        if ($stage === null) {
            return null;
        }
        $equipment = TripGearService::ownedEquipmentOptions($accountId);
        foreach ($stage['data']['gear'] as $i => $item) {
            $stage['data']['gear'][$i]['equipment'] = $item['status'] === 'owned' ? self::matchEquipment($item['item_name'], $equipment) : null;
        }
        $sites = self::siteNames($accountId);
        foreach ($stage['data']['sites'] as $i => $site) {
            $stage['data']['sites'][$i]['linked'] = $sites[mb_strtolower(trim($site['name']))] ?? null;
        }

        return $stage;
    }

    /**
     * @param int|null $tripId existing trip to fill in, or null for a new trip
     * @param string[] $parts which parts to import
     * @return array{trip_id: int, created: bool, added: array<string, int>}
     */
    public static function commit(string $token, int $accountId, int $userId, ?int $tripId, array $parts): array
    {
        $stage = self::preview($token, $accountId);
        if ($stage === null) {
            throw new \InvalidArgumentException('This import has expired. Paste or upload it again.');
        }
        $data = $stage['data'];
        $want = static fn (string $part) => in_array($part, $parts, true);
        $added = ['details' => 0, 'destinations' => 0, 'sites' => 0, 'accommodation' => 0, 'budget' => 0, 'costs' => 0, 'gear' => 0, 'packing' => 0, 'checklist' => 0];

        $picked = [];
        $pdo = Connection::pdo();
        $pdo->beginTransaction();
        try {
            $tripFields = $want('details') ? $data['trip'] : [];
            if ($tripId === null) {
                $input = $tripFields + ['name' => self::fallbackName($data['trip'])];
                $input['name'] = $input['name'] ?? self::fallbackName($data['trip']);
                $trip = TripService::create($accountId, $userId, self::formInput($input));
                $tripId = (int) $trip['id'];
                $created = true;
                $added['details'] = count($tripFields);
            } else {
                $trip = TripService::find($tripId, $accountId);
                if ($trip === null) {
                    throw new \InvalidArgumentException('That trip no longer exists.');
                }
                $created = false;
                $merged = $trip;
                foreach ($tripFields as $field => $value) {
                    $have = $trip[$field] ?? null;
                    $blank = $have === null || $have === '' || (in_array($field, self::BOOL_FIELDS, true) && !(bool) $have);
                    if ($blank && $value !== null && $value !== false) {
                        $merged[$field] = $value;
                        $added['details']++;
                    }
                }
                if ($added['details'] > 0) {
                    TripService::update($tripId, $accountId, $userId, self::formInput($merged));
                }
            }

            if ($want('destinations')) {
                $existing = self::names(TripDestinationService::listForTrip($tripId), 'name');
                foreach ($data['destinations'] as $row) {
                    if (isset($existing[mb_strtolower($row['name'])])) {
                        continue;
                    }
                    $new = TripDestinationService::add($tripId, $row);
                    if ($new !== null && !empty($row['is_selected']) && empty($picked['TripDestinationService'])) {
                        TripDestinationService::select((int) $new['id'], $tripId); // only one can be chosen: the first marked wins
                        $picked['TripDestinationService'] = true;
                    }
                    $added['destinations'] += $new !== null ? 1 : 0;
                }
            }

            if ($want('sites')) {
                $existing = self::names(TripSiteResearchService::listForTrip($tripId), 'name');
                $siteIds = self::siteNames($accountId);
                foreach ($data['sites'] as $row) {
                    if (isset($existing[mb_strtolower($row['name'])])) {
                        continue;
                    }
                    $row['linked_dive_site_id'] = $siteIds[mb_strtolower(trim($row['name']))]['id'] ?? null;
                    foreach (['marine_protected_area'] as $b) {
                        $row[$b] = !empty($row[$b]) ? '1' : '0';
                    }
                    $new = TripSiteResearchService::add($tripId, $row);
                    if ($new !== null && !empty($row['is_selected']) && empty($picked['TripSiteResearchService'])) {
                        TripSiteResearchService::select((int) $new['id'], $tripId); // only one can be chosen: the first marked wins
                        $picked['TripSiteResearchService'] = true;
                    }
                    $added['sites'] += $new !== null ? 1 : 0;
                }
            }

            if ($want('accommodation')) {
                $existing = self::names(TripAccommodationService::listForTrip($tripId), 'name');
                foreach ($data['accommodation'] as $row) {
                    if (isset($existing[mb_strtolower($row['name'])])) {
                        continue;
                    }
                    foreach (['dive_package_included', 'kitchen_available', 'breakfast_included'] as $b) {
                        $row[$b] = !empty($row[$b]) ? '1' : '0';
                    }
                    $new = TripAccommodationService::add($tripId, $row);
                    if ($new !== null && !empty($row['is_selected']) && empty($picked['TripAccommodationService'])) {
                        TripAccommodationService::select((int) $new['id'], $tripId); // only one can be chosen: the first marked wins
                        $picked['TripAccommodationService'] = true;
                    }
                    $added['accommodation'] += $new !== null ? 1 : 0;
                }
            }

            if ($want('budget')) {
                $have = array_column(TripBudgetService::listCategories($tripId), 'planned_amount', 'category');
                foreach ($data['budget'] as $category => $amount) {
                    if ($created || !isset($have[$category]) || (float) $have[$category] == 0.0) {
                        TripBudgetService::setCategory($tripId, $accountId, $category, $amount);
                        $added['budget']++;
                    }
                }
                $costs = array_map(static fn ($c) => $c['cost_date'] . '|' . mb_strtolower((string) $c['description']) . '|' . number_format((float) $c['amount'], 2), TripService::listCosts($tripId, $accountId));
                foreach ($data['costs'] as $cost) {
                    $key = $cost['cost_date'] . '|' . mb_strtolower((string) $cost['description']) . '|' . number_format((float) $cost['amount'], 2);
                    if (!in_array($key, $costs, true)) {
                        TripService::addCost($tripId, $accountId, $cost);
                        $costs[] = $key;
                        $added['costs']++;
                    }
                }
            }

            if ($want('gear')) {
                $existing = self::names(TripGearService::listForTrip($tripId), 'item_name');
                foreach ($stage['data']['gear'] as $item) {
                    if (isset($existing[mb_strtolower($item['item_name'])])) {
                        continue;
                    }
                    $input = ['item_name' => $item['item_name'], 'status' => $item['status'], 'linked_equipment_id' => $item['equipment']['id'] ?? null];
                    if (TripGearService::add($tripId, $accountId, $input) !== null) {
                        $existing[mb_strtolower($item['item_name'])] = true;
                        $added['gear']++;
                    }
                }
            }

            if ($want('packing')) {
                $existing = self::names(TripService::listPackingItems($tripId), 'item_name');
                foreach ($data['packing'] as $item) {
                    if (!isset($existing[mb_strtolower($item)]) && TripService::addPackingItem($tripId, $item) !== null) {
                        $existing[mb_strtolower($item)] = true;
                        $added['packing']++;
                    }
                }
            }

            if ($want('checklist')) {
                $existing = self::names(array_merge(...array_values(TripService::listPlanningItems($tripId))), 'item_text');
                foreach ($data['checklist'] as $item) {
                    $section = $item['section'] ?? 'Destination & Goals';
                    if (!isset($existing[mb_strtolower($item['item_text'])]) && TripService::addPlanningItem($tripId, $section, $item['item_text']) !== null) {
                        $existing[mb_strtolower($item['item_text'])] = true;
                        $added['checklist']++;
                    }
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        @unlink(self::stagePath($token));

        return ['trip_id' => $tripId, 'created' => $created, 'added' => $added];
    }

    /** Trip values → the string form TripService's form parser expects (booleans as '1'/'0'). */
    private static function formInput(array $values): array
    {
        foreach ($values as $field => $value) {
            if (is_bool($value)) {
                $values[$field] = $value ? '1' : '0';
            } elseif (in_array($field, self::BOOL_FIELDS, true)) {
                $values[$field] = (string) (int) (bool) $value;
            } elseif ($value !== null && !is_array($value)) {
                $values[$field] = (string) $value;
            }
        }

        return $values;
    }

    private static function fallbackName(array $trip): string
    {
        if (!empty($trip['name'])) {
            return (string) $trip['name'];
        }
        $place = $trip['destination'] ?? $trip['country'] ?? null;

        return $place ? $place . ' dive trip' : 'Imported trip';
    }

    /** @return array<string, true> lower-cased names already present */
    private static function names(array $rows, string $column): array
    {
        $names = [];
        foreach ($rows as $row) {
            $names[mb_strtolower(trim((string) $row[$column]))] = true;
        }

        return $names;
    }

    /** @return array<string, array{id: int, name: string}> */
    private static function siteNames(int $accountId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT id, name FROM dive_sites WHERE account_id = ?');
        $stmt->execute([$accountId]);
        $out = [];
        foreach ($stmt->fetchAll() as $site) {
            $out[mb_strtolower(trim((string) $site['name']))] = ['id' => (int) $site['id'], 'name' => $site['name']];
        }

        return $out;
    }

    /** Exact name first, then a partial match either way ("BCD" ↔ "Scubapro Hydros Pro BCD"). */
    private static function matchEquipment(string $name, array $equipment): ?array
    {
        $n = mb_strtolower(trim($name));
        $labels = [];
        foreach ($equipment as $e) {
            $full = trim(($e['manufacturer'] ?? '') . ' ' . ($e['model'] ?? ''));
            $labels[] = [(int) $e['id'], $full, array_filter([mb_strtolower($full), mb_strtolower(trim((string) ($e['model'] ?? ''))), mb_strtolower(trim((string) ($e['equipment_type'] ?? '')))])];
        }
        foreach ($labels as [$id, $full, $keys]) {
            if (in_array($n, array_slice($keys, 0, 2), true)) {
                return ['id' => $id, 'name' => $full];
            }
        }
        if (mb_strlen($n) >= 3) {
            foreach ($labels as [$id, $full, $keys]) {
                foreach ($keys as $k) {
                    if (str_contains($k, $n) || str_contains($n, $k)) {
                        return ['id' => $id, 'name' => $full];
                    }
                }
            }
        }

        return null;
    }

    public static function cancel(string $token, int $accountId): void
    {
        if (self::load($token, $accountId) !== null) {
            @unlink(self::stagePath($token));
        }
    }

    private static function load(string $token, int $accountId): ?array
    {
        if (!preg_match('/^[a-f0-9]{24}$/', $token) || !is_file(self::stagePath($token))) {
            return null;
        }
        $stage = json_decode((string) file_get_contents(self::stagePath($token)), true);
        if (!is_array($stage) || (int) ($stage['account_id'] ?? 0) !== $accountId) {
            return null;
        }

        return $stage;
    }

    private static function stageDir(): string
    {
        return storage_path('imports/trips');
    }

    private static function stagePath(string $token): string
    {
        return self::stageDir() . '/' . $token . '.json';
    }

    private static function cleanupOldStages(): void
    {
        foreach (glob(self::stageDir() . '/*.json') ?: [] as $file) {
            if (filemtime($file) < time() - 86400) {
                @unlink($file);
            }
        }
    }
}
