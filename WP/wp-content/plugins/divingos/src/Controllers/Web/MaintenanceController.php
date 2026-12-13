<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Equipment\EquipmentService;
use DivingOS\Modules\Equipment\MaintenanceService;

/** Thin — most actions redirect back to the owning equipment item's show page. */
final class MaintenanceController
{
    /** Cross-equipment overview (brief §11's "dashboard") — the due-status counts plus every equipment item's status and its full maintenance history. */
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $items = EquipmentService::listForAccount($accountId);
        $items = array_map(static function (array $item) {
            $item['due_status'] = MaintenanceService::dueStatusFor($item['latest_next_due_date']);
            return $item;
        }, $items);

        return Response::view('maintenance/index', [
            'title' => 'Maintenance',
            'items' => $items,
            'statusCounts' => EquipmentService::statusCounts($accountId),
            'records' => MaintenanceService::listForAccount($accountId),
            'currency' => $request->user['currency'],
        ]);
    }

    public function store(Request $request): Response
    {
        $equipmentId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (EquipmentService::find($equipmentId, $accountId) === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        if (Csrf::verify($request->input('_csrf'))) {
            try {
                MaintenanceService::create($accountId, (int) $request->user['id'], $equipmentId, $request->all());
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('equipment/' . $equipmentId) . '?maintenance_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('equipment/' . $equipmentId));
    }

    public function destroy(Request $request): Response
    {
        $equipmentId = (int) $request->params['id'];
        $accountId = (int) $request->accountId;

        if (Csrf::verify($request->input('_csrf'))) {
            MaintenanceService::delete((int) $request->params['maintenanceId'], $accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('equipment/' . $equipmentId));
    }
}
