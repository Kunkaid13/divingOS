<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Goals\GoalService;

final class GoalApiController
{
    public function index(Request $request): Response
    {
        return Response::json(['data' => GoalService::listForAccount((int) $request->accountId)]);
    }

    public function store(Request $request): Response
    {
        try {
            $goal = GoalService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $goal], 201);
    }

    public function show(Request $request): Response
    {
        $goal = GoalService::find((int) $request->params['id'], (int) $request->accountId);

        return $goal !== null ? Response::json(['data' => $goal]) : Response::json(['error' => 'Not found'], 404);
    }

    public function abandon(Request $request): Response
    {
        $ok = GoalService::abandon((int) $request->params['id'], (int) $request->accountId);

        return $ok ? Response::json(['data' => GoalService::find((int) $request->params['id'], (int) $request->accountId)]) : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = GoalService::delete((int) $request->params['id'], (int) $request->accountId);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
