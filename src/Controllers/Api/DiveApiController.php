<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\DiveLog\DiveService;

final class DiveApiController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $system = $request->user['measurement_system'];
        $page = max(1, (int) $request->query('page', 1));
        $perPage = 50;

        $dives = DiveService::listForAccount($accountId, $perPage, $perPage * ($page - 1));

        return Response::json([
            'data' => array_map(static fn (array $d) => DiveService::toDisplay($d, $system), $dives),
            'total' => DiveService::countForAccount($accountId),
            'page' => $page,
        ]);
    }

    public function store(Request $request): Response
    {
        try {
            $dive = DiveService::create(
                (int) $request->accountId,
                (int) $request->user['id'],
                $request->all(),
                $request->user['measurement_system'],
            );
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => DiveService::toDisplay($dive, $request->user['measurement_system'])], 201);
    }

    public function show(Request $request): Response
    {
        $dive = DiveService::find((int) $request->params['id'], (int) $request->accountId);
        if ($dive === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        return Response::json(['data' => DiveService::toDisplay($dive, $request->user['measurement_system'])]);
    }

    public function update(Request $request): Response
    {
        try {
            $dive = DiveService::update(
                (int) $request->params['id'],
                (int) $request->accountId,
                (int) $request->user['id'],
                $request->all(),
                $request->user['measurement_system'],
            );
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        if ($dive === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        return Response::json(['data' => DiveService::toDisplay($dive, $request->user['measurement_system'])]);
    }

    public function destroy(Request $request): Response
    {
        $deleted = DiveService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
