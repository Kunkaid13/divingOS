<?php
/** Shared by create.php and edit.php. Expects: $values, $statuses, $formAction, $submitLabel. */
$v = static fn (string $key) => e((string) ($values[$key] ?? ''));
$checked = static fn (string $key) => !empty($values[$key]) ? 'checked' : '';
?>
<form method="post" action="<?= e($formAction) ?>">
  <?= csrf_field() ?>

  <div class="card">
    <h2 class="mt-0">Trip overview</h2>
    <div class="row">
      <div class="form-group" style="flex:1;">
        <label for="name">Trip name *</label>
        <input type="text" id="name" name="name" value="<?= $v('name') ?>" required>
      </div>
      <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status">
          <?php foreach ($statuses as $opt): ?>
            <option value="<?= e($opt) ?>" <?= ($values['status'] ?? 'Planning') === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <div class="row">
      <div class="form-group">
        <label for="destination">Destination</label>
        <input type="text" id="destination" name="destination" value="<?= $v('destination') ?>">
      </div>
      <div class="form-group">
        <label for="country">Country</label>
        <input type="text" id="country" name="country" value="<?= $v('country') ?>">
      </div>
      <div class="form-group">
        <label for="region">Region / area</label>
        <input type="text" id="region" name="region" value="<?= $v('region') ?>">
      </div>
    </div>
    <div class="row">
      <div class="form-group">
        <label for="start_date">Start date</label>
        <input type="date" id="start_date" name="start_date" value="<?= $v('start_date') ?>">
      </div>
      <div class="form-group">
        <label for="end_date">End date</label>
        <input type="date" id="end_date" name="end_date" value="<?= $v('end_date') ?>">
      </div>
      <div class="form-group">
        <label for="dive_operator">Dive operator</label>
        <input type="text" id="dive_operator" name="dive_operator" value="<?= $v('dive_operator') ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="travel_companions">Travel companions</label>
      <input type="text" id="travel_companions" name="travel_companions" value="<?= $v('travel_companions') ?>">
    </div>
    <div class="form-group">
      <label for="trip_reason">Why this destination / this trip?</label>
      <textarea id="trip_reason" name="trip_reason" rows="2"><?= $v('trip_reason') ?></textarea>
    </div>
    <div class="form-group">
      <label for="dream_dive">The dream dive</label>
      <textarea id="dream_dive" name="dream_dive" rows="2" placeholder="The one dive that would make this trip unforgettable"><?= $v('dream_dive') ?></textarea>
    </div>
    <div class="form-group">
      <label for="primary_quest">Primary quest</label>
      <textarea id="primary_quest" name="primary_quest" rows="2" placeholder="The one thing that makes this trip a success"><?= $v('primary_quest') ?></textarea>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Destination selection</h2>
    <div class="form-group">
      <label for="best_time_to_visit">Best time to visit</label>
      <input type="text" id="best_time_to_visit" name="best_time_to_visit" value="<?= $v('best_time_to_visit') ?>">
    </div>
    <div class="row">
      <div class="form-group" style="flex:1;">
        <label for="alternative_destination">Alternative destination considered</label>
        <input type="text" id="alternative_destination" name="alternative_destination" value="<?= $v('alternative_destination') ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="destination_selection_notes">Why this destination won out</label>
      <textarea id="destination_selection_notes" name="destination_selection_notes" rows="2"><?= $v('destination_selection_notes') ?></textarea>
    </div>
    <p class="muted">Rate and compare several candidate destinations side by side on the trip's own page once it's created.</p>
  </div>

  <div class="card">
    <h2 class="mt-0">Logistics</h2>
    <div class="form-group">
      <label for="accommodation">Accommodation</label>
      <textarea id="accommodation" name="accommodation" rows="2"><?= $v('accommodation') ?></textarea>
    </div>
    <div class="form-group">
      <label for="transport">Transport</label>
      <textarea id="transport" name="transport" rows="2"><?= $v('transport') ?></textarea>
    </div>
    <h3>Flights</h3>
    <div class="row">
      <div class="form-group">
        <label for="departure_airport">Departure airport</label>
        <input type="text" id="departure_airport" name="departure_airport" value="<?= $v('departure_airport') ?>">
      </div>
      <div class="form-group">
        <label for="arrival_airport">Arrival airport</label>
        <input type="text" id="arrival_airport" name="arrival_airport" value="<?= $v('arrival_airport') ?>">
      </div>
      <div class="form-group">
        <label for="airline">Airline</label>
        <input type="text" id="airline" name="airline" value="<?= $v('airline') ?>">
      </div>
      <div class="form-group">
        <label for="flight_cost">Flight cost</label>
        <input type="text" id="flight_cost" name="flight_cost" value="<?= $v('flight_cost') ?>">
      </div>
    </div>
    <div class="row">
      <div class="form-group">
        <label for="luggage_allowance">Luggage allowance</label>
        <input type="text" id="luggage_allowance" name="luggage_allowance" value="<?= $v('luggage_allowance') ?>">
      </div>
      <div class="form-group">
        <label for="dive_gear_allowance">Dive gear allowance</label>
        <input type="text" id="dive_gear_allowance" name="dive_gear_allowance" value="<?= $v('dive_gear_allowance') ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="ground_transport_notes">Ground transport (airport transfers, local transport)</label>
      <textarea id="ground_transport_notes" name="ground_transport_notes" rows="2"><?= $v('ground_transport_notes') ?></textarea>
    </div>
    <div class="form-group">
      <label for="rental_vehicle_notes">Rental vehicle</label>
      <textarea id="rental_vehicle_notes" name="rental_vehicle_notes" rows="2"><?= $v('rental_vehicle_notes') ?></textarea>
    </div>
    <div class="form-group">
      <label for="local_logistics_notes">Local logistics (distances, fuel, travel time to sites)</label>
      <textarea id="local_logistics_notes" name="local_logistics_notes" rows="2"><?= $v('local_logistics_notes') ?></textarea>
    </div>
    <div class="form-group">
      <label for="food_notes">Food planning</label>
      <textarea id="food_notes" name="food_notes" rows="2" placeholder="Meal plan, dietary needs, self-catering vs. eating out"><?= $v('food_notes') ?></textarea>
    </div>
    <div class="form-group">
      <label for="bookings">Bookings</label>
      <textarea id="bookings" name="bookings" rows="2" placeholder="Confirmation numbers, references..."><?= $v('bookings') ?></textarea>
    </div>
    <div class="form-group">
      <label for="contacts">Contacts</label>
      <textarea id="contacts" name="contacts" rows="2"><?= $v('contacts') ?></textarea>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Diving requirements</h2>
    <div class="row">
      <div class="form-group">
        <label for="required_certification">Minimum certification required</label>
        <input type="text" id="required_certification" name="required_certification" value="<?= $v('required_certification') ?>">
      </div>
      <div class="form-group" style="flex:1;">
        <label for="required_specialties">Specialty certifications (nitrox, deep, wreck, drift...)</label>
        <input type="text" id="required_specialties" name="required_specialties" value="<?= $v('required_specialties') ?>">
      </div>
    </div>
    <div class="row">
      <div class="form-group">
        <label for="min_logged_dives_required">Minimum logged dives required</label>
        <input type="text" id="min_logged_dives_required" name="min_logged_dives_required" value="<?= $v('min_logged_dives_required') ?>">
      </div>
      <div class="form-group">
        <label for="recommended_logged_dives">Recommended logged dives</label>
        <input type="text" id="recommended_logged_dives" name="recommended_logged_dives" value="<?= $v('recommended_logged_dives') ?>">
      </div>
      <div class="form-group">
        <label for="recent_diving_requirement">Recent-diving requirement</label>
        <input type="text" id="recent_diving_requirement" name="recent_diving_requirement" placeholder="e.g. dived in the last 6 months" value="<?= $v('recent_diving_requirement') ?>">
      </div>
    </div>
    <div class="form-group">
      <label for="experience_gaps">Experience gaps / training needed before this trip</label>
      <textarea id="experience_gaps" name="experience_gaps" rows="2"><?= $v('experience_gaps') ?></textarea>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Safety &amp; insurance</h2>
    <h3>DAN</h3>
    <div class="row">
      <div class="form-group">
        <label style="font-weight:400;"><input type="checkbox" name="dan_membership_active" value="1" <?= $checked('dan_membership_active') ?>> DAN membership active</label>
      </div>
      <div class="form-group">
        <label for="dan_coverage_type">Coverage type</label>
        <input type="text" id="dan_coverage_type" name="dan_coverage_type" value="<?= $v('dan_coverage_type') ?>">
      </div>
      <div class="form-group">
        <label for="dan_coverage_expiry">Coverage expiry</label>
        <input type="date" id="dan_coverage_expiry" name="dan_coverage_expiry" value="<?= $v('dan_coverage_expiry') ?>">
      </div>
    </div>
    <h3>Travel insurance</h3>
    <div class="row">
      <div class="form-group">
        <label for="travel_insurance_provider">Provider</label>
        <input type="text" id="travel_insurance_provider" name="travel_insurance_provider" value="<?= $v('travel_insurance_provider') ?>">
      </div>
      <div class="form-group">
        <label for="insurance_policy_number">Policy number</label>
        <input type="text" id="insurance_policy_number" name="insurance_policy_number" value="<?= $v('insurance_policy_number') ?>">
      </div>
      <div class="form-group">
        <label for="insurance_coverage_dates">Coverage dates</label>
        <input type="text" id="insurance_coverage_dates" name="insurance_coverage_dates" value="<?= $v('insurance_coverage_dates') ?>">
      </div>
    </div>
    <div class="row">
      <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="insurance_medical_coverage" value="1" <?= $checked('insurance_medical_coverage') ?>> Medical coverage</label></div>
      <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="insurance_dive_coverage" value="1" <?= $checked('insurance_dive_coverage') ?>> Dive coverage</label></div>
      <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="insurance_equipment_coverage" value="1" <?= $checked('insurance_equipment_coverage') ?>> Equipment coverage</label></div>
      <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="insurance_cancellation_coverage" value="1" <?= $checked('insurance_cancellation_coverage') ?>> Cancellation coverage</label></div>
    </div>
    <h3>Emergency</h3>
    <div class="row">
      <div class="form-group">
        <label for="emergency_fund_amount">Emergency fund</label>
        <input type="text" id="emergency_fund_amount" name="emergency_fund_amount" value="<?= $v('emergency_fund_amount') ?>">
      </div>
      <div class="form-group" style="flex:1;">
        <label for="backup_payment_method">Backup payment method</label>
        <input type="text" id="backup_payment_method" name="backup_payment_method" value="<?= $v('backup_payment_method') ?>">
      </div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Travel documentation</h2>
    <h3>Passport</h3>
    <div class="row">
      <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="passport_valid" value="1" <?= $checked('passport_valid') ?>> Passport valid for this trip</label></div>
      <div class="form-group">
        <label for="passport_expiry">Passport expiry</label>
        <input type="date" id="passport_expiry" name="passport_expiry" value="<?= $v('passport_expiry') ?>">
      </div>
      <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="passport_copies_stored" value="1" <?= $checked('passport_copies_stored') ?>> Copies stored securely</label></div>
    </div>
    <h3>Visa</h3>
    <div class="row">
      <div class="form-group"><label style="font-weight:400;"><input type="checkbox" name="visa_required" value="1" <?= $checked('visa_required') ?>> Visa required</label></div>
      <div class="form-group">
        <label for="visa_type">Type</label>
        <input type="text" id="visa_type" name="visa_type" value="<?= $v('visa_type') ?>">
      </div>
      <div class="form-group">
        <label for="visa_status">Status</label>
        <input type="text" id="visa_status" name="visa_status" value="<?= $v('visa_status') ?>">
      </div>
      <div class="form-group">
        <label for="visa_deadline">Application deadline</label>
        <input type="date" id="visa_deadline" name="visa_deadline" value="<?= $v('visa_deadline') ?>">
      </div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Savings plan</h2>
    <div class="form-group">
      <label for="current_savings">Current savings</label>
      <input type="text" id="current_savings" name="current_savings" value="<?= $v('current_savings') ?>">
    </div>
    <p class="muted">Set planned amounts per budget category, and track actual spending, on the trip's own page.</p>
  </div>

  <div class="card">
    <h2 class="mt-0">Trip outcome &amp; debrief</h2>
    <div class="form-group">
      <label for="best_dive_notes">Best dive</label>
      <textarea id="best_dive_notes" name="best_dive_notes" rows="2"><?= $v('best_dive_notes') ?></textarea>
    </div>
    <div class="form-group">
      <label for="worst_challenge_notes">Biggest challenge</label>
      <textarea id="worst_challenge_notes" name="worst_challenge_notes" rows="2"><?= $v('worst_challenge_notes') ?></textarea>
    </div>
    <div class="form-group">
      <label for="lessons_learned">Lessons learned</label>
      <textarea id="lessons_learned" name="lessons_learned" rows="2"><?= $v('lessons_learned') ?></textarea>
    </div>
    <div class="row">
      <div class="form-group">
        <label for="final_rating">Final rating (1-5)</label>
        <input type="text" id="final_rating" name="final_rating" style="width:60px;" value="<?= $v('final_rating') ?>">
      </div>
      <div class="form-group"><label style="font-weight:400;align-self:center;"><input type="checkbox" name="would_return" value="1" <?= $checked('would_return') ?>> Would return</label></div>
    </div>
  </div>

  <div class="card">
    <h2 class="mt-0">Notes</h2>
    <div class="form-group">
      <textarea id="notes" name="notes" rows="3" placeholder="General notes — also doubles as your key memories once the trip is done"><?= $v('notes') ?></textarea>
    </div>
  </div>

  <button type="submit" class="btn btn-primary"><?= e($submitLabel) ?></button>
  <a href="<?= e(app_url('trips')) ?>" class="btn btn-secondary">Cancel</a>
</form>
