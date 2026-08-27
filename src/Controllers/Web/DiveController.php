<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Support\Units;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\DiveLog\DiveSignatureService;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Modules\Equipment\EquipmentService;
use DivingOS\Modules\Journal\JournalService;
use DivingOS\Modules\Media\MediaService;
use DivingOS\Modules\Species\SpeciesEncounterService;
use DivingOS\Modules\Species\SpeciesService;
use DivingOS\Modules\Trips\TripService;

final class DiveController
{
    private const PER_PAGE = 20;

    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $page = max(1, (int) $request->query('page', 1));
        $dives = DiveService::listForAccount($accountId, self::PER_PAGE, self::PER_PAGE * ($page - 1));
        $total = DiveService::countForAccount($accountId);
        $system = $request->user['measurement_system'];

        return Response::view('dives/index', [
            'title' => 'Dive Log',
            'dives' => array_map(static fn (array $d) => DiveService::toDisplay($d, $system), $dives),
            'depthLabel' => Units::depthLabel($system),
            'page' => $page,
            'totalPages' => max(1, (int) ceil($total / self::PER_PAGE)),
        ]);
    }

    public function create(Request $request): Response
    {
        return Response::view('dives/create', [
            'title' => 'Log a dive',
            'values' => ['dive_number' => DiveService::suggestNextDiveNumber((int) $request->accountId)],
            'system' => $request->user['measurement_system'],
            'options' => $this->options((int) $request->accountId),
            'selectedEquipmentIds' => [],
            'selectedSpeciesIds' => [],
        ]);
    }

    public function store(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('dives/create'));
        }

        $accountId = (int) $request->accountId;
        $userId = (int) $request->user['id'];
        $equipmentIds = $this->equipmentIdsFrom($request);
        $speciesIds = $this->speciesIdsFrom($request);

        try {
            $input = $this->resolveSiteFields($request->all(), $accountId, $userId);
            $dive = DiveService::create($accountId, $userId, $input, $request->user['measurement_system']);
        } catch (\InvalidArgumentException $e) {
            return Response::view('dives/create', [
                'title' => 'Log a dive',
                'values' => $request->all(),
                'system' => $request->user['measurement_system'],
                'options' => $this->options($accountId),
                'selectedEquipmentIds' => $equipmentIds,
                'selectedSpeciesIds' => $speciesIds,
                'error' => $e->getMessage(),
            ]);
        }

        EquipmentService::syncDiveEquipment((int) $dive['id'], $equipmentIds, $accountId);
        SpeciesEncounterService::syncDiveSpecies((int) $dive['id'], $speciesIds, $accountId, $dive['dive_date']);

        return Response::redirect(app_url('dives/' . $dive['id']));
    }

    public function show(Request $request): Response
    {
        $dive = DiveService::find((int) $request->params['id'], (int) $request->accountId);
        if ($dive === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        $trip = $dive['trip_id'] ? TripService::find((int) $dive['trip_id'], (int) $request->accountId) : null;
        // Ocean/Landlocked lives on the site (a location property, not a per-dive one) — fetched here for display, never duplicated onto the dive itself.
        $site = $dive['dive_site_id'] ? DiveSiteService::find((int) $dive['dive_site_id'], (int) $request->accountId) : null;

        return Response::view('dives/show', [
            'title' => 'Dive #' . ($dive['dive_number'] ?? $dive['id']),
            'dive' => DiveService::toDisplay($dive, $request->user['measurement_system']),
            'media' => MediaService::listForAccount((int) $request->accountId, 'dive', (int) $dive['id']),
            'equipmentUsed' => EquipmentService::equipmentForDive((int) $dive['id'], (int) $request->accountId),
            'speciesSeen' => SpeciesEncounterService::speciesForDive((int) $dive['id'], (int) $request->accountId),
            'journalEntries' => JournalService::entriesForDive((int) $dive['id'], (int) $request->accountId),
            'trip' => $trip,
            'waterBodyType' => $site['water_body_type'] ?? null,
            'signatures' => DiveSignatureService::listForDive((int) $dive['id'], (int) $request->accountId),
        ]);
    }

    public function edit(Request $request): Response
    {
        $dive = DiveService::find((int) $request->params['id'], (int) $request->accountId);
        if ($dive === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }
        $display = DiveService::toDisplay($dive, $request->user['measurement_system']);

        return Response::view('dives/edit', [
            'title' => 'Edit dive',
            'diveId' => $dive['id'],
            'values' => DiveService::toFormValues($display),
            'system' => $request->user['measurement_system'],
            'options' => $this->options((int) $request->accountId),
            'selectedEquipmentIds' => EquipmentService::equipmentIdsForDive((int) $dive['id']),
            'selectedSpeciesIds' => SpeciesEncounterService::speciesIdsForDive((int) $dive['id']),
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->params['id'];
        $accountId = (int) $request->accountId;
        $userId = (int) $request->user['id'];
        $equipmentIds = $this->equipmentIdsFrom($request);
        $speciesIds = $this->speciesIdsFrom($request);

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('dives/' . $id . '/edit'));
        }

        try {
            $input = $this->resolveSiteFields($request->all(), $accountId, $userId);
            $dive = DiveService::update($id, $accountId, $userId, $input, $request->user['measurement_system']);
        } catch (\InvalidArgumentException $e) {
            return Response::view('dives/edit', [
                'title' => 'Edit dive',
                'diveId' => $id,
                'values' => $request->all(),
                'system' => $request->user['measurement_system'],
                'options' => $this->options($accountId),
                'selectedEquipmentIds' => $equipmentIds,
                'selectedSpeciesIds' => $speciesIds,
                'error' => $e->getMessage(),
            ]);
        }

        if ($dive === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        EquipmentService::syncDiveEquipment($id, $equipmentIds, $accountId);
        SpeciesEncounterService::syncDiveSpecies($id, $speciesIds, $accountId, $dive['dive_date']);

        return Response::redirect(app_url('dives/' . $id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            DiveService::delete($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('dives'));
    }

    public function saveSignature(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            try {
                DiveSignatureService::save(
                    $id,
                    (int) $request->accountId,
                    (int) $request->user['id'],
                    (string) $request->input('role'),
                    (string) $request->input('signer_name', ''),
                    (string) $request->input('signature_data', '')
                );
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('dives/' . $id) . '?signature_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('dives/' . $id));
    }

    public function deleteSignature(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            DiveSignatureService::delete($id, (int) $request->accountId, (int) $request->user['id'], (string) $request->params['role']);
        }

        return Response::redirect(app_url('dives/' . $id));
    }

    /**
     * The dive form offers either an existing-site dropdown or a
     * "new site name" text field. Whichever was used, this resolves both
     * dive_site_id and the dive_site_name display cache before DiveService
     * ever sees the input — DiveService itself stays unaware of DiveSites.
     */
    private function resolveSiteFields(array $input, int $accountId, int $userId): array
    {
        $siteId = (int) ($input['dive_site_id'] ?? 0);
        if ($siteId > 0) {
            $site = DiveSiteService::find($siteId, $accountId);
            if ($site !== null) {
                $input['dive_site_id'] = $site['id'];
                $input['dive_site_name'] = $site['name'];
            }
            return $input;
        }

        $newName = trim((string) ($input['dive_site_name_new'] ?? ''));
        if ($newName !== '') {
            $site = DiveSiteService::quickCreate($accountId, $userId, $newName);
            $input['dive_site_id'] = $site['id'];
            $input['dive_site_name'] = $site['name'];
        } else {
            $input['dive_site_id'] = null;
        }

        return $input;
    }

    private function equipmentIdsFrom(Request $request): array
    {
        $raw = $request->input('equipment_ids', []);

        return is_array($raw) ? array_map('intval', $raw) : [];
    }

    private function speciesIdsFrom(Request $request): array
    {
        $raw = $request->input('species_ids', []);

        return is_array($raw) ? array_map('intval', $raw) : [];
    }

    private function options(int $accountId): array
    {
        return [
            'diveTypes' => DiveService::DIVE_TYPES,
            'currentOptions' => DiveService::CURRENT_OPTIONS,
            'swellOptions' => DiveService::SWELL_OPTIONS,
            'tideOptions' => DiveService::TIDE_OPTIONS,
            'gasTypes' => DiveService::GAS_TYPES,
            'entryMethods' => DiveService::ENTRY_METHODS,
            'sites' => DiveSiteService::listForAccount($accountId),
            'equipment' => EquipmentService::listForAccount($accountId),
            'trips' => TripService::listForAccount($accountId),
            'species' => SpeciesService::browseForAccount($accountId),
        ];
    }
}
