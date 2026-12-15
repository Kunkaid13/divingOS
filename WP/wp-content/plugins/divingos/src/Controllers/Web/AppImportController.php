<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\AppImport\AppExportService;
use DivingOS\Modules\AppImport\AppImportService;

/** The phone app page: upload → review → import for the app's export file, and the file for the app to import. */
final class AppImportController
{
    public function show(Request $request): Response
    {
        return $this->form($request);
    }

    public function upload(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('app-import'));
        }
        $file = $request->files('import_file')[0] ?? null;
        try {
            if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new \InvalidArgumentException('Choose the file you exported from the app.');
            }
            if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new \InvalidArgumentException('That file is larger than this server accepts (' . ini_get('upload_max_filesize') . ').');
            }
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new \InvalidArgumentException('The file did not upload. Try again.');
            }
            $token = AppImportService::stage((int) $request->accountId, basename((string) $file['name']), (string) file_get_contents($file['tmp_name']));
        } catch (\InvalidArgumentException $e) {
            return $this->form($request, $e->getMessage());
        }

        return Response::redirect(app_url('app-import/' . $token));
    }

    public function preview(Request $request): Response
    {
        $token = (string) $request->params['token'];
        $preview = AppImportService::preview($token, (int) $request->accountId, (int) $request->user['id']);
        if ($preview === null) {
            return $this->form($request, 'That import has expired. Upload the file again.');
        }

        return Response::view('app-import/preview', ['title' => 'Review app import', 'token' => $token, 'preview' => $preview]);
    }

    public function commit(Request $request): Response
    {
        $token = (string) $request->params['token'];
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('app-import/' . $token));
        }
        try {
            $result = AppImportService::commit(
                $token,
                (int) $request->accountId,
                (int) $request->user['id'],
                (array) ($request->input('groups') ?? []),
                $request->input('phone_wins') === '1'
            );
        } catch (\InvalidArgumentException $e) {
            return $this->form($request, $e->getMessage());
        }

        return Response::view('app-import/done', ['title' => 'App import finished', 'result' => $result]);
    }

    public function cancel(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            AppImportService::cancel((string) $request->params['token'], (int) $request->accountId);
        }

        return Response::redirect(app_url('app-import'));
    }

    /** The file the app reads under "Import from the website". */
    public function export(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('app-import'));
        }
        $export = AppExportService::build((int) $request->accountId, (int) $request->user['id']);

        return Response::file($export['json'], 'application/json', 'divingos-website-' . date('Y-m-d') . '.json', false);
    }

    private function form(Request $request, ?string $error = null): Response
    {
        return Response::view('app-import/upload', [
            'title' => 'Phone app',
            'error' => $error,
            'counts' => AppExportService::counts((int) $request->accountId),
        ]);
    }
}
