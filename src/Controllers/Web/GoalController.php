<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Certifications\CertificationService;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\Goals\GoalService;

final class GoalController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;

        return Response::view('goals/index', [
            'title' => 'Goals',
            'goals' => GoalService::listForAccount($accountId),
            'types' => GoalService::TYPES,
            'diveTypes' => DiveService::DIVE_TYPES,
            'certifications' => CertificationService::listForAccount($accountId),
        ]);
    }

    public function store(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                GoalService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('goals') . '?goal_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('goals'));
    }

    public function abandon(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            GoalService::abandon((int) $request->params['id'], (int) $request->accountId);
        }

        return Response::redirect(app_url('goals'));
    }

    public function reactivate(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            GoalService::reactivate((int) $request->params['id'], (int) $request->accountId);
        }

        return Response::redirect(app_url('goals'));
    }

    public function markAchieved(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            GoalService::markCustomAchieved((int) $request->params['id'], (int) $request->accountId);
        }

        return Response::redirect(app_url('goals'));
    }

    public function destroy(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            GoalService::delete((int) $request->params['id'], (int) $request->accountId);
        }

        return Response::redirect(app_url('goals'));
    }
}
