<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Trips\TripService;

final class TripApiController
{
    public function index(Request $request): Response
    {
        return Response::json(['data' => TripService::listForAccount((int) $request->accountId)]);
    }

    public function store(Request $request): Response
    {
        try {
            $trip = TripService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $trip], 201);
    }

    public function show(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $trip = TripService::find((int) $request->params['id'], $accountId);
        if ($trip === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        $trip['summary'] = TripService::summary((int) $trip['id'], $accountId);

        return Response::json(['data' => $trip]);
    }

    public function update(Request $request): Response
    {
        try {
            $trip = TripService::update((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return $trip !== null ? Response::json(['data' => $trip]) : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = TripService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }

    // --- Costs -------------------------------------------------------

    public function listCosts(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;
        if (TripService::find($tripId, $accountId) === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        return Response::json(['data' => TripService::listCosts($tripId, $accountId)]);
    }

    public function addCost(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;
        if (TripService::find($tripId, $accountId) === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        try {
            $cost = TripService::addCost($tripId, $accountId, $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $cost], 201);
    }

    public function deleteCost(Request $request): Response
    {
        $deleted = TripService::deleteCost((int) $request->params['costId'], (int) $request->params['id'], (int) $request->accountId);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }

    // --- Packing list --------------------------------------------------

    public function listPacking(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        return Response::json(['data' => TripService::listPackingItems($tripId)]);
    }

    public function addPacking(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        $item = TripService::addPackingItem($tripId, (string) $request->input('item_name', ''));

        return $item !== null ? Response::json(['data' => $item], 201) : Response::json(['error' => 'item_name is required'], 422);
    }

    public function togglePacking(Request $request): Response
    {
        $tripId = (int) $request->params['id'];
        if (TripService::find($tripId, (int) $request->accountId) === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        TripService::togglePackingItem((int) $request->params['itemId'], $tripId);

        return Response::json(['toggled' => true]);
    }

    public function deletePacking(Request $request): Response
    {
        $deleted = TripService::deletePackingItem((int) $request->params['itemId'], (int) $request->params['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
