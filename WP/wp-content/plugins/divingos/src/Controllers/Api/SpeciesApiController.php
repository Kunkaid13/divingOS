<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Species\SpeciesEncounterService;
use DivingOS\Modules\Species\SpeciesGoalService;
use DivingOS\Modules\Species\SpeciesService;
use DivingOS\Modules\Species\SpeciesTrackingService;

final class SpeciesApiController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $filters = array_filter([
            'category' => (string) $request->query('category', ''),
            'difficulty' => (string) $request->query('difficulty', ''),
            'search' => (string) $request->query('search', ''),
        ]);

        return Response::json(['data' => SpeciesService::browseForAccount($accountId, $filters)]);
    }

    public function store(Request $request): Response
    {
        try {
            $species = SpeciesService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $species], 201);
    }

    public function show(Request $request): Response
    {
        $species = SpeciesService::find((int) $request->params['id'], (int) $request->accountId);

        return $species !== null ? Response::json(['data' => $species]) : Response::json(['error' => 'Not found'], 404);
    }

    public function update(Request $request): Response
    {
        try {
            $species = SpeciesService::update((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return $species !== null ? Response::json(['data' => $species]) : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = SpeciesService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }

    public function toggleWanted(Request $request): Response
    {
        try {
            $isWanted = SpeciesTrackingService::toggleWanted((int) $request->params['id'], (int) $request->accountId);
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 404);
        }

        return Response::json(['is_wanted' => $isWanted]);
    }

    public function listEncounters(Request $request): Response
    {
        $speciesId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;
        if (SpeciesService::find($speciesId, $accountId) === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        return Response::json(['data' => SpeciesEncounterService::listForSpecies($speciesId, $accountId)]);
    }

    public function addEncounter(Request $request): Response
    {
        $speciesId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        try {
            $encounter = SpeciesEncounterService::add($speciesId, $accountId, $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $encounter], 201);
    }

    public function deleteEncounter(Request $request): Response
    {
        $deleted = SpeciesEncounterService::delete((int) $request->params['encounterId'], (int) $request->params['id'], (int) $request->accountId);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }

    public function stats(Request $request): Response
    {
        return Response::json(['data' => SpeciesTrackingService::speciesStats((int) $request->accountId)]);
    }

    public function listGoals(Request $request): Response
    {
        return Response::json(['data' => SpeciesGoalService::listForAccount((int) $request->accountId)]);
    }

    public function storeGoal(Request $request): Response
    {
        try {
            $goal = SpeciesGoalService::create((int) $request->accountId, $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $goal], 201);
    }

    public function deleteGoal(Request $request): Response
    {
        $deleted = SpeciesGoalService::delete((int) $request->params['id'], (int) $request->accountId);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
