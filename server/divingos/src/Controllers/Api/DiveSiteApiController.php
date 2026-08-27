<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\DiveSites\DiveSiteService;

final class DiveSiteApiController
{
    public function index(Request $request): Response
    {
        $system = $request->user['measurement_system'];
        $sites = DiveSiteService::listForAccount((int) $request->accountId);

        return Response::json(['data' => array_map(static fn (array $s) => DiveSiteService::toDisplay($s, $system), $sites)]);
    }

    public function store(Request $request): Response
    {
        try {
            $site = DiveSiteService::create(
                (int) $request->accountId,
                (int) $request->user['id'],
                $request->all(),
                $request->user['measurement_system'],
            );
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => DiveSiteService::toDisplay($site, $request->user['measurement_system'])], 201);
    }

    public function show(Request $request): Response
    {
        $site = DiveSiteService::find((int) $request->params['id'], (int) $request->accountId);
        if ($site === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        return Response::json(['data' => DiveSiteService::toDisplay($site, $request->user['measurement_system'])]);
    }

    public function update(Request $request): Response
    {
        try {
            $site = DiveSiteService::update(
                (int) $request->params['id'],
                (int) $request->accountId,
                (int) $request->user['id'],
                $request->all(),
                $request->user['measurement_system'],
            );
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return $site !== null
            ? Response::json(['data' => DiveSiteService::toDisplay($site, $request->user['measurement_system'])])
            : Response::json(['error' => 'Not found'], 404);
    }

    public function favourite(Request $request): Response
    {
        $site = DiveSiteService::toggleFavourite((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $site !== null
            ? Response::json(['data' => DiveSiteService::toDisplay($site, $request->user['measurement_system'])])
            : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = DiveSiteService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
