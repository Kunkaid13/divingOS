<?php

declare(strict_types=1);

namespace DivingOS\Admin;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Species\SpeciesService;

/** Kept separate from AdminController, same as MaintenanceController staying separate from EquipmentController. */
final class SpeciesReviewController
{
    public function index(Request $request): Response
    {
        return Response::view('admin/species-review', [
            'title' => 'Species Review',
            'pending' => SpeciesService::adminListPendingReview(),
        ], 'layouts/admin');
    }

    public function promote(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            SpeciesService::promote((int) $request->params['id'], (int) $request->user['id']);
        }

        return Response::redirect(app_url('admin/species-review'));
    }

    public function reject(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            SpeciesService::reject((int) $request->params['id'], (int) $request->user['id']);
        }

        return Response::redirect(app_url('admin/species-review'));
    }
}
