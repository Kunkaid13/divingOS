<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Equipment\EquipmentService;
use DivingOS\Modules\Equipment\MaintenanceService;

final class MaintenanceApiController
{
    public function index(Request $request): Response
    {
        $equipmentId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (EquipmentService::find($equipmentId, $accountId) === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        return Response::json(['data' => MaintenanceService::listForEquipment($equipmentId, $accountId)]);
    }

    public function store(Request $request): Response
    {
        $equipmentId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (EquipmentService::find($equipmentId, $accountId) === null) {
            return Response::json(['error' => 'Not found'], 404);
        }

        try {
            $record = MaintenanceService::create($accountId, (int) $request->user['id'], $equipmentId, $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $record], 201);
    }

    public function destroy(Request $request): Response
    {
        $deleted = MaintenanceService::delete((int) $request->params['maintenanceId'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
