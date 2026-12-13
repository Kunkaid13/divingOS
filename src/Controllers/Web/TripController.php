<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Modules\ModuleRegistry;
use DivingOS\Modules\Conditions\ConditionsService;
use DivingOS\Modules\Media\MediaService;
use DivingOS\Modules\Trips\TripAccommodationService;
use DivingOS\Modules\Trips\TripBudgetService;
use DivingOS\Modules\Trips\TripDestinationService;
use DivingOS\Modules\Trips\TripGearService;
use DivingOS\Modules\Trips\TripService;
use DivingOS\Modules\Trips\TripSiteResearchService;

final class TripController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $trips = TripService::listForAccount($accountId);

        $covers = [];
        foreach ($trips as $trip) {
            $hero = \DivingOS\Modules\Trips\TripAlbumService::heroImage((int) $trip['id'], $accountId);
            $covers[(int) $trip['id']] = $hero ? (int) $hero['id'] : null;
        }

        // The trip previewed on the right: ?trip=<id>, else the next one coming up, else the newest.
        $selectedId = (int) $request->query('trip', 0);
        $selected = null;
        foreach ($trips as $trip) {
            if ((int) $trip['id'] === $selectedId) {
                $selected = $trip;
            }
        }
        if ($selected === null) {
            $upcoming = array_filter($trips, static fn ($t) => $t['status'] !== 'Cancelled' && ($t['end_date'] === null || $t['end_date'] >= date('Y-m-d')));
            usort($upcoming, static fn ($a, $b) => strcmp((string) ($a['start_date'] ?? '9999'), (string) ($b['start_date'] ?? '9999')));
            $selected = $upcoming[0] ?? ($trips[0] ?? null);
        }

        return Response::view('trips/index', [
            'title' => 'Trips',
            'trips' => $trips,
            'covers' => $covers,
            'selected' => $selected,
            'selectedProgress' => $selected ? TripService::planningProgress((int) $selected['id']) : null,
        ]);
    }

    public function create(Request $request): Response
    {
        return Response::view('trips/create', [
            'title' => 'Plan a trip',
            'values' => [],
            'statuses' => TripService::STATUSES,
        ]);
    }

    public function store(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('trips/create'));
        }

        try {
            $trip = TripService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('trips/create', [
                'title' => 'Plan a trip',
                'values' => $request->all(),
                'statuses' => TripService::STATUSES,
                'error' => $e->getMessage(),
            ]);
        }

        return Response::redirect(app_url('trips/' . $trip['id']));
    }

    public function show(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $trip = TripService::find((int) $request->params['id'], $accountId);
        if ($trip === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        $weatherEnabled = ModuleRegistry::isEnabledForAccount('weather', $accountId);
        $tidesEnabled = ModuleRegistry::isEnabledForAccount('tides', $accountId);
        $conditions = null;
        $conditionsSite = null;
        if ($weatherEnabled || $tidesEnabled) {
            $conditionsSite = TripService::primaryDiveSiteForTrip((int) $trip['id'], $accountId);
            if ($conditionsSite !== null) {
                $conditions = ConditionsService::forLocation((float) $conditionsSite['latitude'], (float) $conditionsSite['longitude'], $trip['start_date']);
            }
        }

        return Response::view('trips/show', [
            'title' => $trip['name'],
            'trip' => $trip,
            'summary' => TripService::summary((int) $trip['id'], $accountId),
            'dives' => TripService::divesForTrip((int) $trip['id'], $accountId),
            'costs' => TripService::listCosts((int) $trip['id'], $accountId),
            'costCategories' => TripService::COST_CATEGORIES,
            'packingItems' => TripService::listPackingItems((int) $trip['id']),
            'media' => MediaService::listForAccount($accountId, 'trip', (int) $trip['id']),
            'currency' => $request->user['currency'],
            'conditions' => $conditions,
            'conditionsSite' => $conditionsSite,
            'weatherEnabled' => $weatherEnabled,
            'tidesEnabled' => $tidesEnabled,
            'planningItems' => TripService::listPlanningItems((int) $trip['id']),
            'planningProgress' => TripService::planningProgress((int) $trip['id']),
            'planningSections' => TripService::PLANNING_SECTIONS,
            'diveHistory' => TripService::diveHistoryForDestination($accountId, $trip['destination']),
            'destinationOptions' => TripDestinationService::listForTrip((int) $trip['id']),
            'destinationRatingFields' => TripDestinationService::RATING_FIELDS,
            'candidateSites' => TripSiteResearchService::listForTrip((int) $trip['id']),
            'accommodationOptions' => TripAccommodationService::listForTrip((int) $trip['id']),
            'accommodationTypes' => TripAccommodationService::TYPES,
            'gearItems' => TripGearService::listForTrip((int) $trip['id']),
            'ownedEquipment' => TripGearService::ownedEquipmentOptions($accountId),
            'gearStatuses' => TripGearService::STATUSES,
            'gearStatusLabels' => TripGearService::STATUS_LABELS,
            'budgetSummary' => TripBudgetService::summary((int) $trip['id'], $accountId),
            'savingsPlan' => TripBudgetService::savingsPlan($trip, $accountId),
        ]);
    }

    public function edit(Request $request): Response
    {
        $trip = TripService::find((int) $request->params['id'], (int) $request->accountId);
        if ($trip === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('trips/edit', [
            'title' => 'Edit trip',
            'tripId' => $trip['id'],
            'values' => $trip,
            'statuses' => TripService::STATUSES,
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('trips/' . $id . '/edit'));
        }

        try {
            $trip = TripService::update($id, (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('trips/edit', [
                'title' => 'Edit trip',
                'tripId' => $id,
                'values' => $request->all(),
                'statuses' => TripService::STATUSES,
                'error' => $e->getMessage(),
            ]);
        }

        if ($trip === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::redirect(app_url('trips/' . $id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            TripService::delete($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('trips'));
    }

    public function addCost(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (TripService::find($tripId, $accountId) === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        if (Csrf::verify($request->input('_csrf'))) {
            try {
                TripService::addCost($tripId, $accountId, $request->all());
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('trips/' . $tripId) . '?cost_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('trips/' . $tripId));
    }

    public function deleteCost(Request $request): Response
    {
        $tripId = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            TripService::deleteCost((int) $request->params['costId'], $tripId, (int) $request->accountId);
        }

        return Response::redirect(app_url('trips/' . $tripId));
    }

    public function addPackingItem(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (TripService::find($tripId, $accountId) === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        if (Csrf::verify($request->input('_csrf'))) {
            TripService::addPackingItem($tripId, (string) $request->input('item_name', ''));
        }

        return Response::redirect(app_url('trips/' . $tripId));
    }

    public function togglePackingItem(Request $request): Response
    {
        $tripId = (int) $request->params['id'];

        if (TripService::find($tripId, (int) $request->accountId) !== null && Csrf::verify($request->input('_csrf'))) {
            TripService::togglePackingItem((int) $request->params['itemId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId));
    }

    public function deletePackingItem(Request $request): Response
    {
        $tripId = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            TripService::deletePackingItem((int) $request->params['itemId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId));
    }

    public function addPlanningItem(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (TripService::find($tripId, $accountId) === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        if (Csrf::verify($request->input('_csrf'))) {
            TripService::addPlanningItem($tripId, (string) $request->input('section', ''), (string) $request->input('item_text', ''));
        }

        return Response::redirect(app_url('trips/' . $tripId));
    }

    public function togglePlanningItem(Request $request): Response
    {
        $tripId = (int) $request->params['id'];

        if (TripService::find($tripId, (int) $request->accountId) !== null && Csrf::verify($request->input('_csrf'))) {
            TripService::togglePlanningItem((int) $request->params['itemId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId));
    }

    public function deletePlanningItem(Request $request): Response
    {
        $tripId = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            TripService::deletePlanningItem((int) $request->params['itemId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId));
    }

    public function updateSavings(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (Csrf::verify($request->input('_csrf'))) {
            try {
                TripService::updateSavings($tripId, $accountId, $request->input('current_savings'));
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('trips/' . $tripId) . '?budget_error=' . urlencode($e->getMessage()) . '#budget');
            }
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#budget');
    }

    // --- Destination Selection ------------------------------------------

    public function addDestinationOption(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }
        if (Csrf::verify($request->input('_csrf'))) {
            TripDestinationService::add($tripId, $request->all());
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#destinations');
    }

    public function selectDestinationOption(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) !== null && Csrf::verify($request->input('_csrf'))) {
            TripDestinationService::select((int) $request->params['optionId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#destinations');
    }

    public function deleteDestinationOption(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (Csrf::verify($request->input('_csrf'))) {
            TripDestinationService::delete((int) $request->params['optionId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#destinations');
    }

    // --- Dive Site Research -----------------------------------------------

    public function addCandidateSite(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }
        if (Csrf::verify($request->input('_csrf'))) {
            TripSiteResearchService::add($tripId, $request->all());
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#sites');
    }

    public function selectCandidateSite(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) !== null && Csrf::verify($request->input('_csrf'))) {
            TripSiteResearchService::select((int) $request->params['siteId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#sites');
    }

    public function deleteCandidateSite(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (Csrf::verify($request->input('_csrf'))) {
            TripSiteResearchService::delete((int) $request->params['siteId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#sites');
    }

    // --- Accommodation Planning --------------------------------------------

    public function addAccommodationOption(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }
        if (Csrf::verify($request->input('_csrf'))) {
            TripAccommodationService::add($tripId, $request->all());
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#accommodation');
    }

    public function selectAccommodationOption(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) !== null && Csrf::verify($request->input('_csrf'))) {
            TripAccommodationService::select((int) $request->params['optionId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#accommodation');
    }

    public function deleteAccommodationOption(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (Csrf::verify($request->input('_csrf'))) {
            TripAccommodationService::delete((int) $request->params['optionId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#accommodation');
    }

    // --- Gear Requirements ---------------------------------------------------

    public function addGearItem(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;
        if (TripService::find($tripId, $accountId) === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }
        if (Csrf::verify($request->input('_csrf'))) {
            TripGearService::add($tripId, $accountId, $request->all());
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#gear');
    }

    public function setGearItemStatus(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) !== null && Csrf::verify($request->input('_csrf'))) {
            TripGearService::setStatus((int) $request->params['itemId'], $tripId, (string) $request->input('status', ''));
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#gear');
    }

    public function deleteGearItem(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (Csrf::verify($request->input('_csrf'))) {
            TripGearService::delete((int) $request->params['itemId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#gear');
    }

    // --- Budget & Savings Plan ----------------------------------------------

    public function setBudgetCategory(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (Csrf::verify($request->input('_csrf'))) {
            try {
                TripBudgetService::setCategory($tripId, $accountId, (string) $request->input('category', ''), $request->input('planned_amount', 0));
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('trips/' . $tripId) . '?budget_error=' . urlencode($e->getMessage()) . '#budget');
            }
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#budget');
    }

    public function deleteBudgetCategory(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (Csrf::verify($request->input('_csrf'))) {
            TripBudgetService::deleteCategory((int) $request->params['categoryId'], $tripId);
        }

        return Response::redirect(app_url('trips/' . $tripId) . '#budget');
    }
}
