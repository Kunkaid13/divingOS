<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Media\MediaService;
use DivingOS\Modules\Species\SpeciesEncounterService;
use DivingOS\Modules\Species\SpeciesGoalService;
use DivingOS\Modules\Species\SpeciesService;
use DivingOS\Modules\Species\SpeciesTrackingService;

final class SpeciesController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $filters = array_filter([
            'category' => (string) $request->query('category', ''),
            'difficulty' => (string) $request->query('difficulty', ''),
            'habitat' => (string) $request->query('habitat', ''),
            'search' => (string) $request->query('search', ''),
        ]);

        $species = SpeciesService::browseForAccount($accountId, $filters);
        $species = array_map(function (array $s) use ($accountId) {
            $tracking = SpeciesTrackingService::getTracking((int) $s['id'], $accountId);
            $s['is_wanted'] = (bool) ($tracking['is_wanted'] ?? false);
            $s['status'] = SpeciesTrackingService::statusFor((int) $s['encounter_count'], $s['is_wanted']);
            $s['is_editable'] = SpeciesService::isEditable($s, $accountId);
            return $s;
        }, $species);

        // Per-category counts for the sidebar, honouring every filter except category itself.
        $categoryCounts = array_fill_keys(SpeciesService::CATEGORIES, 0);
        foreach (SpeciesService::browseForAccount($accountId, array_diff_key($filters, ['category' => true])) as $row) {
            $key = (string) ($row['category'] ?? 'Other');
            $categoryCounts[$key] = ($categoryCounts[$key] ?? 0) + 1;
        }

        return Response::view('species/index', [
            'title' => 'Species',
            'species' => $species,
            'categoryCounts' => $categoryCounts,
            'covers' => MediaService::coverImages($accountId, 'species', array_column($species, 'id')),
            'filters' => $filters,
            'categories' => SpeciesService::CATEGORIES,
            'difficulties' => SpeciesService::DIFFICULTIES,
            'statusCounts' => SpeciesTrackingService::statusCounts($accountId),
        ]);
    }

    public function create(Request $request): Response
    {
        return Response::view('species/create', [
            'title' => 'Add a custom species',
            'values' => [],
            'categories' => SpeciesService::CATEGORIES,
            'difficulties' => SpeciesService::DIFFICULTIES,
            'conservationStatuses' => SpeciesService::CONSERVATION_STATUSES,
            'groupOptions' => SpeciesService::groupOptions((int) $request->accountId),
        ]);
    }

    public function store(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('species/create'));
        }
        $accountId = (int) $request->accountId;

        try {
            $species = SpeciesService::create($accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('species/create', [
                'title' => 'Add a custom species',
                'values' => $request->all(),
                'categories' => SpeciesService::CATEGORIES,
                'difficulties' => SpeciesService::DIFFICULTIES,
                'conservationStatuses' => SpeciesService::CONSERVATION_STATUSES,
                'groupOptions' => SpeciesService::groupOptions($accountId),
                'error' => $e->getMessage(),
            ]);
        }

        return Response::redirect(app_url('species/' . $species['id']));
    }

    public function show(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $species = SpeciesService::find((int) $request->params['id'], $accountId);
        if ($species === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        $tracking = SpeciesTrackingService::getTracking((int) $species['id'], $accountId);
        $isWanted = (bool) ($tracking['is_wanted'] ?? false);

        return Response::view('species/show', [
            'title' => $species['common_name'],
            'species' => $species,
            'isEditable' => SpeciesService::isEditable($species, $accountId),
            'isWanted' => $isWanted,
            'personalNotes' => $tracking['notes'] ?? '',
            'status' => SpeciesTrackingService::statusFor((int) $species['encounter_count'], $isWanted),
            'aliases' => SpeciesService::listAliases((int) $species['id']),
            'scientificNames' => SpeciesService::listScientificNames((int) $species['id']),
            'children' => SpeciesService::childrenOf((int) $species['id'], $accountId),
            'encounters' => SpeciesEncounterService::listForSpecies((int) $species['id'], $accountId),
            'diveLocations' => SpeciesEncounterService::diveLocationsForSpecies((int) $species['id'], $accountId),
            'foundAt' => \DivingOS\Modules\DiveSites\DiveSiteSpeciesService::sitesForSpecies((int) $species['id'], $accountId),
            'media' => MediaService::listForAccount($accountId, 'species', (int) $species['id']),
        ]);
    }

    public function edit(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $species = SpeciesService::find((int) $request->params['id'], $accountId);
        if (!SpeciesService::isEditable($species, $accountId)) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('species/edit', [
            'title' => 'Edit species',
            'speciesId' => $species['id'],
            'values' => $species,
            'categories' => SpeciesService::CATEGORIES,
            'difficulties' => SpeciesService::DIFFICULTIES,
            'conservationStatuses' => SpeciesService::CONSERVATION_STATUSES,
            'groupOptions' => SpeciesService::groupOptions($accountId),
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('species/' . $id . '/edit'));
        }

        try {
            $species = SpeciesService::update($id, $accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('species/edit', [
                'title' => 'Edit species',
                'speciesId' => $id,
                'values' => $request->all(),
                'categories' => SpeciesService::CATEGORIES,
                'difficulties' => SpeciesService::DIFFICULTIES,
                'conservationStatuses' => SpeciesService::CONSERVATION_STATUSES,
                'groupOptions' => SpeciesService::groupOptions($accountId),
                'error' => $e->getMessage(),
            ]);
        }

        if ($species === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::redirect(app_url('species/' . $id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            SpeciesService::delete($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('species'));
    }

    public function toggleWanted(Request $request): Response
    {
        $id = (int) $request->params['id'];
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                SpeciesTrackingService::toggleWanted($id, (int) $request->accountId);
            } catch (\InvalidArgumentException) {
                return Response::view('errors/404', [], 'layouts/app', 404);
            }
        }

        return Response::redirect(app_url('species/' . $id));
    }

    public function updateNotes(Request $request): Response
    {
        $id = (int) $request->params['id'];
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                SpeciesTrackingService::updateNotes($id, (int) $request->accountId, (string) $request->input('notes', ''));
            } catch (\InvalidArgumentException) {
                return Response::view('errors/404', [], 'layouts/app', 404);
            }
        }

        return Response::redirect(app_url('species/' . $id));
    }

    public function addEncounter(Request $request): Response
    {
        $speciesId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (Csrf::verify($request->input('_csrf'))) {
            try {
                SpeciesEncounterService::add($speciesId, $accountId, $request->all());
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('species/' . $speciesId) . '?encounter_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('species/' . $speciesId));
    }

    public function deleteEncounter(Request $request): Response
    {
        $speciesId = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            SpeciesEncounterService::delete((int) $request->params['encounterId'], $speciesId, (int) $request->accountId);
        }

        return Response::redirect(app_url('species/' . $speciesId));
    }

    public function stats(Request $request): Response
    {
        return Response::view('species/stats', [
            'title' => 'Species Stats',
            'stats' => SpeciesTrackingService::speciesStats((int) $request->accountId),
        ]);
    }

    public function goals(Request $request): Response
    {
        return Response::view('species/goals', [
            'title' => 'Species Goals',
            'goals' => SpeciesGoalService::listForAccount((int) $request->accountId),
            'categories' => SpeciesService::CATEGORIES,
        ]);
    }

    public function storeGoal(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                SpeciesGoalService::create((int) $request->accountId, $request->all());
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('species/goals') . '?goal_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('species/goals'));
    }

    public function abandonGoal(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            SpeciesGoalService::abandon((int) $request->params['id'], (int) $request->accountId);
        }

        return Response::redirect(app_url('species/goals'));
    }

    public function deleteGoal(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            SpeciesGoalService::delete((int) $request->params['id'], (int) $request->accountId);
        }

        return Response::redirect(app_url('species/goals'));
    }
}
