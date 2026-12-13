<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Equipment\EquipmentService;
use DivingOS\Modules\Equipment\MaintenanceService;
use DivingOS\Modules\Media\MediaService;

final class EquipmentController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $items = EquipmentService::listForAccount($accountId);
        $items = array_map(static function (array $item) {
            $item['due_status'] = MaintenanceService::dueStatusFor($item['latest_next_due_date']);
            return $item;
        }, $items);

        return Response::view('equipment/index', [
            'title' => 'Equipment',
            'items' => $items,
            'statusCounts' => EquipmentService::statusCounts($accountId),
            'covers' => MediaService::coverImages($accountId, 'equipment', array_column($items, 'id')),
            'currency' => $request->user['currency'],
        ]);
    }

    public function create(Request $request): Response
    {
        return Response::view('equipment/create', [
            'title' => 'Add equipment',
            'values' => [],
            'equipmentTypes' => EquipmentService::EQUIPMENT_TYPES,
            'statuses' => EquipmentService::STATUSES,
        ]);
    }

    public function store(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('equipment/create'));
        }

        try {
            $item = EquipmentService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('equipment/create', [
                'title' => 'Add equipment',
                'values' => $request->all(),
                'equipmentTypes' => EquipmentService::EQUIPMENT_TYPES,
                'statuses' => EquipmentService::STATUSES,
                'error' => $e->getMessage(),
            ]);
        }

        return Response::redirect(app_url('equipment/' . $item['id']));
    }

    public function show(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $item = EquipmentService::find((int) $request->params['id'], $accountId);
        if ($item === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('equipment/show', [
            'title' => trim(($item['manufacturer'] ?? '') . ' ' . ($item['model'] ?? '') . ' ' . $item['equipment_type']),
            'item' => $item,
            'dueStatus' => MaintenanceService::dueStatusFor($item['latest_next_due_date'] ?? null),
            'maintenance' => MaintenanceService::listForEquipment((int) $item['id'], $accountId),
            'maintenanceTypes' => MaintenanceService::TYPES,
            'dives' => EquipmentService::divesForEquipment((int) $item['id'], $accountId),
            'media' => MediaService::listForAccount($accountId, 'equipment', (int) $item['id']),
            'currency' => $request->user['currency'],
        ]);
    }

    public function edit(Request $request): Response
    {
        $item = EquipmentService::find((int) $request->params['id'], (int) $request->accountId);
        if ($item === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('equipment/edit', [
            'title' => 'Edit equipment',
            'itemId' => $item['id'],
            'values' => $item,
            'equipmentTypes' => EquipmentService::EQUIPMENT_TYPES,
            'statuses' => EquipmentService::STATUSES,
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('equipment/' . $id . '/edit'));
        }

        try {
            $item = EquipmentService::update($id, (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('equipment/edit', [
                'title' => 'Edit equipment',
                'itemId' => $id,
                'values' => $request->all(),
                'equipmentTypes' => EquipmentService::EQUIPMENT_TYPES,
                'statuses' => EquipmentService::STATUSES,
                'error' => $e->getMessage(),
            ]);
        }

        if ($item === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::redirect(app_url('equipment/' . $id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            EquipmentService::delete($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('equipment'));
    }
}
