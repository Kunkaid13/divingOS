<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Media\StorageService;
use DivingOS\Modules\Media\MediaService;

final class MediaController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;

        return Response::view('media/index', [
            'title' => 'Media Library',
            'items' => MediaService::listForAccount($accountId),
            'usedBytes' => MediaService::storageUsedBytes($accountId),
        ]);
    }

    public function store(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $userId = (int) $request->user['id'];
        $redirectTo = (string) $request->input('redirect_to', 'media');

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url($redirectTo));
        }

        $entityType = $request->input('entity_type') ?: null;
        $entityId = $request->input('entity_id') ? (int) $request->input('entity_id') : null;

        $result = MediaService::upload($accountId, $userId, $request->files('files'), $entityType, $entityId);

        $suffix = $result['errors'] !== [] ? '?media_errors=' . urlencode(implode('; ', $result['errors'])) : '';

        return Response::redirect(app_url($redirectTo) . $suffix);
    }

    public function file(Request $request): Response
    {
        return $this->stream($request, thumbnail: false);
    }

    public function thumb(Request $request): Response
    {
        return $this->stream($request, thumbnail: true);
    }

    private function stream(Request $request, bool $thumbnail): Response
    {
        $media = MediaService::find((int) $request->params['id'], (int) $request->accountId);
        if ($media === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        $storage = new StorageService();
        $path = $media['path'];
        $mimeType = $media['mime_type'];

        if ($thumbnail) {
            $meta = $media['meta'] ? json_decode($media['meta'], true) : [];
            if (empty($meta['thumbnail_path']) || !$storage->exists($meta['thumbnail_path'])) {
                return Response::view('errors/404', [], 'layouts/app', 404);
            }
            $path = $meta['thumbnail_path'];
            $mimeType = 'image/jpeg';
        }

        if (!$storage->exists($path)) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::file($storage->get($path), $mimeType, $media['original_filename']);
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->params['id'];
        $redirectTo = (string) $request->input('redirect_to', 'media');

        if (Csrf::verify($request->input('_csrf'))) {
            MediaService::delete($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url($redirectTo));
    }
}
