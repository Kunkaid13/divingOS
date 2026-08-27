<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\BucketList\BucketListService;

final class BucketListApiController
{
    public function index(Request $request): Response
    {
        return Response::json(['data' => BucketListService::listForAccount((int) $request->accountId)]);
    }

    public function store(Request $request): Response
    {
        try {
            $item = BucketListService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $item], 201);
    }

    public function show(Request $request): Response
    {
        $item = BucketListService::find((int) $request->params['id'], (int) $request->accountId);

        return $item !== null ? Response::json(['data' => $item]) : Response::json(['error' => 'Not found'], 404);
    }

    public function update(Request $request): Response
    {
        try {
            $item = BucketListService::update((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return $item !== null ? Response::json(['data' => $item]) : Response::json(['error' => 'Not found'], 404);
    }

    public function markDone(Request $request): Response
    {
        $diveId = $request->input('linked_dive_id');
        $ok = BucketListService::markDone(
            (int) $request->params['id'],
            (int) $request->accountId,
            (int) $request->user['id'],
            $diveId !== null && $diveId !== '' ? (int) $diveId : null
        );

        return $ok ? Response::json(['data' => BucketListService::find((int) $request->params['id'], (int) $request->accountId)]) : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = BucketListService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }
}
