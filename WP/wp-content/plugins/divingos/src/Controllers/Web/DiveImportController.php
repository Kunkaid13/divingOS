<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\DiveLog\DiveImportService;

final class DiveImportController
{
    public function show(Request $request): Response
    {
        return Response::view('dives/import/upload', ['title' => 'Import dives']);
    }

    public function upload(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('dives/import'));
        }

        $files = $request->files('import_file');
        if ($files === []) {
            return Response::view('dives/import/upload', ['title' => 'Import dives', 'error' => 'Choose a file to import.']);
        }

        try {
            $import = DiveImportService::upload((int) $request->accountId, (int) $request->user['id'], $files[0]);
        } catch (\InvalidArgumentException $e) {
            return Response::view('dives/import/upload', ['title' => 'Import dives', 'error' => $e->getMessage()]);
        }

        return Response::redirect(app_url('dives/import/' . $import['id']));
    }

    public function preview(Request $request): Response
    {
        $importId = (int) $request->params['id'];
        $preview = DiveImportService::preview($importId, (int) $request->accountId);
        if ($preview === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('dives/import/preview', ['title' => 'Review import', 'preview' => $preview]);
    }

    public function commit(Request $request): Response
    {
        $importId = (int) $request->params['id'];

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('dives/import/' . $importId));
        }

        try {
            $result = DiveImportService::commit($importId, (int) $request->accountId, (int) $request->user['id']);
        } catch (\InvalidArgumentException $e) {
            return Response::redirect(app_url('dives/import/' . $importId) . '?import_error=' . urlencode($e->getMessage()));
        }

        $query = http_build_query(['imported' => 1] + $result);

        return Response::redirect(app_url('dives') . '?' . $query);
    }

    public function cancel(Request $request): Response
    {
        $importId = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            DiveImportService::cancel($importId, (int) $request->accountId);
        }

        return Response::redirect(app_url('dives/import'));
    }
}
