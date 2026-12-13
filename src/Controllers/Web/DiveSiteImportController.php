<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\DiveSites\DiveSiteImportService;

final class DiveSiteImportController
{
    public function show(Request $request): Response
    {
        return Response::view('dive-sites/import/upload', ['title' => 'Import dive sites']);
    }

    public function template(Request $request): Response
    {
        return Response::file(DiveSiteImportService::templateCsv(), 'text/csv; charset=utf-8', 'divingos-dive-sites-template.csv', false);
    }

    public function upload(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('dive-sites/import'));
        }

        $files = $request->files('import_file');
        if ($files === []) {
            return Response::view('dive-sites/import/upload', ['title' => 'Import dive sites', 'error' => 'Choose a file to import.']);
        }

        try {
            $token = DiveSiteImportService::upload((int) $request->accountId, $files[0]);
        } catch (\InvalidArgumentException $e) {
            return Response::view('dive-sites/import/upload', ['title' => 'Import dive sites', 'error' => $e->getMessage()]);
        }

        return Response::redirect(app_url('dive-sites/import/' . $token));
    }

    public function preview(Request $request): Response
    {
        $preview = DiveSiteImportService::preview((string) $request->params['token'], (int) $request->accountId);
        if ($preview === null) {
            return Response::view('dive-sites/import/upload', ['title' => 'Import dive sites', 'error' => 'That import has expired. Upload the file again.']);
        }

        return Response::view('dive-sites/import/preview', [
            'title' => 'Review dive sites',
            'token' => (string) $request->params['token'],
            'preview' => $preview,
            'system' => $request->user['measurement_system'],
        ]);
    }

    public function commit(Request $request): Response
    {
        $token = (string) $request->params['token'];
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('dive-sites/import/' . $token));
        }

        $selected = (array) ($request->input('rows') ?? []);
        $duplicates = $request->input('duplicates') === 'fill' ? 'fill' : 'skip';

        try {
            $result = DiveSiteImportService::commit($token, (int) $request->accountId, (int) $request->user['id'], $selected, $duplicates);
        } catch (\InvalidArgumentException $e) {
            return Response::view('dive-sites/import/upload', ['title' => 'Import dive sites', 'error' => $e->getMessage()]);
        }

        return Response::redirect(app_url('dive-sites') . '?' . http_build_query(['imported' => 1] + $result));
    }

    public function cancel(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            DiveSiteImportService::cancel((string) $request->params['token'], (int) $request->accountId);
        }

        return Response::redirect(app_url('dive-sites'));
    }
}
