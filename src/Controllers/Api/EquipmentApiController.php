<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Equipment\EquipmentService;

final class EquipmentApiController
{
    public function index(Request $request): Response
    {
        return Response::json(['data' => EquipmentService::listForAccount((int) $request->accountId)]);
    }

    public function store(Request $request): Response
    {
        try {
            $item = EquipmentService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $item], 201);
    }

    public function show(Request $request): Response
    {
        $item = EquipmentService::find((int) $request->params['id'], (int) $request->accountId);

        return $item !== null ? Response::json(['data' => $item]) : Response::json(['error' => 'Not found'], 404);
    }

    public function update(Request $request): Response
    {
        try {
            $item = EquipmentService::update((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return $item !== null ? Response::json(['data' => $item]) : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = EquipmentService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
