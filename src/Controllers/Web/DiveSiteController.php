<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Modules\ModuleRegistry;
use DivingOS\Core\Support\Units;
use DivingOS\Modules\Conditions\ConditionsService;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Modules\DiveSites\DiveSiteSpeciesService;
use DivingOS\Services\Maps\MapProvider;
use DivingOS\Modules\Media\MediaService;

final class DiveSiteController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $system = $request->user['measurement_system'];

        $all = DiveSiteService::listForAccount($accountId);

        // Sidebar filters (all optional): country, site type and a depth band on typical depth.
        $filters = [
            'country' => trim((string) $request->query('country', '')),
            'type' => trim((string) $request->query('type', '')),
            'depth' => (string) $request->query('depth', ''),
        ];
        $depthBands = ['shallow' => [null, 12], 'mid' => [12, 30], 'deep' => [30, null]];
        $sites = array_values(array_filter($all, static function (array $s) use ($filters, $depthBands): bool {
            if ($filters['country'] !== '' && (string) $s['country'] !== $filters['country']) {
                return false;
            }
            if ($filters['type'] !== '' && (string) $s['site_type'] !== $filters['type']) {
                return false;
            }
            if (isset($depthBands[$filters['depth']])) {
                [$min, $max] = $depthBands[$filters['depth']];
                $d = $s['typical_depth_m'] !== null ? (float) $s['typical_depth_m'] : null;
                if ($d === null || ($min !== null && $d < $min) || ($max !== null && $d >= $max)) {
                    return false;
                }
            }

            return true;
        }));

        $provider = MapProvider::current();

        return Response::view('dive-sites/index', [
            'title' => 'Dive Sites',
            'sites' => array_map(static fn (array $s) => DiveSiteService::toDisplay($s, $system), $sites),
            'totalSites' => count($all),
            'filters' => $filters,
            'countries' => array_values(array_unique(array_filter(array_map(static fn ($s) => (string) $s['country'], $all)))),
            'types' => array_values(array_unique(array_filter(array_map(static fn ($s) => (string) $s['site_type'], $all)))),
            'tileUrlTemplate' => $provider->tileUrlTemplate(),
            'attribution' => $provider->attribution(),
            'maxZoom' => $provider->maxZoom(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Response::view('dive-sites/create', [
            'title' => 'Add a dive site',
            'values' => [],
            'system' => $request->user['measurement_system'],
            'siteTypes' => DiveSiteService::SITE_TYPES,
            'waterBodyTypes' => DiveSiteService::WATER_BODY_TYPES,
        ]);
    }

    public function store(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('dive-sites/create'));
        }

        try {
            $site = DiveSiteService::create(
                (int) $request->accountId,
                (int) $request->user['id'],
                $request->all(),
                $request->user['measurement_system'],
            );
        } catch (\InvalidArgumentException $e) {
            return Response::view('dive-sites/create', [
                'title' => 'Add a dive site',
                'values' => $request->all(),
                'system' => $request->user['measurement_system'],
                'siteTypes' => DiveSiteService::SITE_TYPES,
            'waterBodyTypes' => DiveSiteService::WATER_BODY_TYPES,
                'error' => $e->getMessage(),
            ]);
        }

        return Response::redirect(app_url('dive-sites/' . $site['id']));
    }

    public function show(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $site = DiveSiteService::find((int) $request->params['id'], $accountId);
        if ($site === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }
        $system = $request->user['measurement_system'];

        $conditions = null;
        $hasCoords = $site['latitude'] !== null && $site['longitude'] !== null;
        if ($hasCoords && (ModuleRegistry::isEnabledForAccount('weather', $accountId) || ModuleRegistry::isEnabledForAccount('tides', $accountId))) {
            $conditions = ConditionsService::forLocation((float) $site['latitude'], (float) $site['longitude']);
        }

        return Response::view('dive-sites/show', [
            'title' => $site['name'],
            'site' => DiveSiteService::toDisplay($site, $system),
            'dives' => DiveSiteService::divesAtSite((int) $site['id'], $accountId),
            'depthLabel' => Units::depthLabel($system),
            'media' => MediaService::listForAccount($accountId, 'dive_site', (int) $site['id']),
            'conditions' => $conditions,
            'weatherEnabled' => ModuleRegistry::isEnabledForAccount('weather', $accountId),
            'tidesEnabled' => ModuleRegistry::isEnabledForAccount('tides', $accountId),
            'siteSpecies' => DiveSiteSpeciesService::listForSite((int) $site['id'], $accountId),
            'speciesOptions' => DiveSiteSpeciesService::speciesOptions($accountId),
            'likelihoods' => DiveSiteSpeciesService::LIKELIHOODS,
        ]);
    }

    public function addSpecies(Request $request): Response
    {
        $id = (int) $request->params['id'];
        $back = app_url('dive-sites/' . $id) . '#marine-life';
        if (!Csrf::verify($request->input('_csrf')) || !ModuleRegistry::isEnabledForAccount('species.tracking', (int) $request->accountId)) {
            return Response::redirect($back);
        }

        $names = preg_split('/\s*[;\n]\s*/', (string) $request->input('species_name', '')) ?: [];
        $added = 0;
        try {
            foreach (array_filter($names, static fn ($n) => trim($n) !== '') as $name) {
                $result = DiveSiteSpeciesService::linkByName($id, (int) $request->accountId, (int) $request->user['id'], $name, (string) $request->input('likelihood', ''));
                $added += $result['linked'] ? 1 : 0;
            }
        } catch (\InvalidArgumentException $e) {
            return Response::redirect(app_url('dive-sites/' . $id) . '?species_error=' . urlencode($e->getMessage()) . '#marine-life');
        }

        return Response::redirect(app_url('dive-sites/' . $id) . '?species_added=' . $added . '#marine-life');
    }

    public function removeSpecies(Request $request): Response
    {
        $id = (int) $request->params['id'];
        if (Csrf::verify($request->input('_csrf'))) {
            DiveSiteSpeciesService::unlink((int) $request->params['linkId'], $id, (int) $request->accountId);
        }

        return Response::redirect(app_url('dive-sites/' . $id) . '#marine-life');
    }

    public function edit(Request $request): Response
    {
        $site = DiveSiteService::find((int) $request->params['id'], (int) $request->accountId);
        if ($site === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }
        $system = $request->user['measurement_system'];

        return Response::view('dive-sites/edit', [
            'title' => 'Edit ' . $site['name'],
            'siteId' => $site['id'],
            'values' => DiveSiteService::toFormValues(DiveSiteService::toDisplay($site, $system)),
            'system' => $system,
            'siteTypes' => DiveSiteService::SITE_TYPES,
            'waterBodyTypes' => DiveSiteService::WATER_BODY_TYPES,
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('dive-sites/' . $id . '/edit'));
        }

        try {
            $site = DiveSiteService::update(
                $id,
                (int) $request->accountId,
                (int) $request->user['id'],
                $request->all(),
                $request->user['measurement_system'],
            );
        } catch (\InvalidArgumentException $e) {
            return Response::view('dive-sites/edit', [
                'title' => 'Edit site',
                'siteId' => $id,
                'values' => $request->all(),
                'system' => $request->user['measurement_system'],
                'siteTypes' => DiveSiteService::SITE_TYPES,
            'waterBodyTypes' => DiveSiteService::WATER_BODY_TYPES,
                'error' => $e->getMessage(),
            ]);
        }

        if ($site === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::redirect(app_url('dive-sites/' . $id));
    }

    public function favourite(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            DiveSiteService::toggleFavourite($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('dive-sites/' . $id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            DiveSiteService::delete($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('dive-sites'));
    }
}
