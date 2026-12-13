<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\Journal\JournalService;

final class JournalApiController
{
    public function index(Request $request): Response
    {
        return Response::json(['data' => JournalService::listForAccount((int) $request->accountId)]);
    }

    public function store(Request $request): Response
    {
        $accountId = (int) $request->accountId;

        try {
            $entry = JournalService::create($accountId, (int) $request->user['id'], $this->resolveDiveField($request->all(), $accountId));
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return Response::json(['data' => $entry], 201);
    }

    public function show(Request $request): Response
    {
        $entry = JournalService::find((int) $request->params['id'], (int) $request->accountId);

        return $entry !== null ? Response::json(['data' => $entry]) : Response::json(['error' => 'Not found'], 404);
    }

    public function update(Request $request): Response
    {
        $accountId = (int) $request->accountId;

        try {
            $entry = JournalService::update((int) $request->params['id'], $accountId, (int) $request->user['id'], $this->resolveDiveField($request->all(), $accountId));
        } catch (\InvalidArgumentException $e) {
            return Response::json(['error' => $e->getMessage()], 422);
        }

        return $entry !== null ? Response::json(['data' => $entry]) : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = JournalService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }

    private function resolveDiveField(array $input, int $accountId): array
    {
        $diveId = (int) ($input['dive_id'] ?? 0);
        if ($diveId > 0 && DiveService::find($diveId, $accountId) === null) {
            $input['dive_id'] = null;
        }

        return $input;
    }
}
