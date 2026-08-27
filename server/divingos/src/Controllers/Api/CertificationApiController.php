<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Certifications\CertificationService;

final class CertificationApiController
{
    public function index(Request $request): Response
    {
        return Response::json(['data' => CertificationService::listForAccount((int) $request->accountId)]);
    }

    public function store(Request $request): Response
    {
        try {
            $item = CertificationService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $item], 201);
    }

    public function show(Request $request): Response
    {
        $item = CertificationService::find((int) $request->params['id'], (int) $request->accountId);

        return $item !== null ? Response::json(['data' => $item]) : Response::json(['error' => 'Not found'], 404);
    }

    public function update(Request $request): Response
    {
        try {
            $item = CertificationService::update((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return $item !== null ? Response::json(['data' => $item]) : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = CertificationService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
