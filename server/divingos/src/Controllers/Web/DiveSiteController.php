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
use DivingOS\Modules\Media\MediaService;

final class DiveSiteController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $system = $request->user['measurement_system'];

        return Response::view('dive-sites/index', [
            'title' => 'Dive Sites',
            'sites' => array_map(static fn (array $s) => DiveSiteService::toDisplay($s, $system), DiveSiteService::listForAccount($accountId)),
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
        ]);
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
