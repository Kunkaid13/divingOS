<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Modules\ModuleRegistry;
use DivingOS\Modules\Conditions\ConditionsService;
use DivingOS\Modules\Media\MediaService;
use DivingOS\Modules\Trips\TripService;

final class TripController
{
    public function index(Request $request): Response
    {
        return Response::view('trips/index', [
            'title' => 'Trips',
            'trips' => TripService::listForAccount((int) $request->accountId),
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
}
