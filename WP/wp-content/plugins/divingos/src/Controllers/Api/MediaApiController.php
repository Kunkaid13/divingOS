<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Media\MediaService;

final class MediaApiController
{
    public function index(Request $request): Response
    {
        $items = MediaService::listForAccount((int) $request->accountId);

        return Response::json([
            'data' => array_map([$this, 'withUrls'], $items),
            'storage_used_bytes' => MediaService::storageUsedBytes((int) $request->accountId),
        ]);
    }

    public function store(Request $request): Response
    {
        $entityType = $request->input('entity_type') ?: null;
        $entityId = $request->input('entity_id') ? (int) $request->input('entity_id') : null;

        $result = MediaService::upload(
            (int) $request->accountId,
            (int) $request->user['id'],
            $request->files('files'),
            $entityType,
            $entityId,
        );

        return Response::json([
            'data' => array_map([$this, 'withUrls'], $result['created']),
            'errors' => $result['errors'],
        ], $result['created'] !== [] ? 201 : 422);
    }

    public function show(Request $request): Response
    {
        $media = MediaService::find((int) $request->params['id'], (int) $request->accountId);

        return $media !== null
            ? Response::json(['data' => $this->withUrls($media)])
            : Response::json(['error' => 'Not found'], 404);
    }

    public function destroy(Request $request): Response
    {
        $deleted = MediaService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);

        return $deleted ? Response::json(['deleted' => true]) : Response::json(['error' => 'Not found'], 404);
    }

    /** File bytes are always fetched via /media/{id}/file — this just tells API clients where. */
    private function withUrls(array $media): array
    {
        $media['file_url'] = app_url('media/' . $media['id'] . '/file');
        $meta = $media['meta'] ? json_decode($media['meta'], true) : [];
        $media['thumbnail_url'] = !empty($meta['thumbnail_path']) ? app_url('media/' . $media['id'] . '/thumb') : null;

        return $media;
    }
}
