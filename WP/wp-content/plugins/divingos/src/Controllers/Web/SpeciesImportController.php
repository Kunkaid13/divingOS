<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Species\SpeciesImportService;

final class SpeciesImportController
{
    public function show(Request $request): Response
    {
        return Response::view('species/import/upload', ['title' => 'Import species']);
    }

    public function template(Request $request): Response
    {
        return Response::file(SpeciesImportService::templateCsv(), 'text/csv; charset=utf-8', 'divingos-species-template.csv', false);
    }

    public function upload(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('species/import'));
        }

        $files = $request->files('import_file');
        $pasted = trim((string) $request->input('pasted'));
        if ($files === [] && $pasted === '') {
            return Response::view('species/import/upload', ['title' => 'Import species', 'error' => 'Choose a file or paste a list of species.']);
        }

        try {
            $token = $files !== []
                ? SpeciesImportService::upload((int) $request->accountId, $files[0])
                : SpeciesImportService::stage((int) $request->accountId, 'Pasted list', $pasted);
        } catch (\InvalidArgumentException $e) {
            return Response::view('species/import/upload', ['title' => 'Import species', 'error' => $e->getMessage()]);
        }

        return Response::redirect(app_url('species/import/' . $token));
    }

    public function preview(Request $request): Response
    {
        $preview = SpeciesImportService::preview((string) $request->params['token'], (int) $request->accountId);
        if ($preview === null) {
            return Response::view('species/import/upload', ['title' => 'Import species', 'error' => 'That import has expired. Upload the file again.']);
        }

        return Response::view('species/import/preview', [
            'title' => 'Review species',
            'token' => (string) $request->params['token'],
            'preview' => $preview,
        ]);
    }

    public function commit(Request $request): Response
    {
        $token = (string) $request->params['token'];
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('species/import/' . $token));
        }

        $selected = (array) ($request->input('rows') ?? []);
        $duplicates = $request->input('existing') === 'skip' ? 'skip' : 'fill';

        try {
            $result = SpeciesImportService::commit($token, (int) $request->accountId, (int) $request->user['id'], $selected, $duplicates);
        } catch (\InvalidArgumentException $e) {
            return Response::view('species/import/upload', ['title' => 'Import species', 'error' => $e->getMessage()]);
        }

        return Response::redirect(app_url('species') . '?' . http_build_query(['imported' => 1] + $result));
    }

    public function cancel(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            SpeciesImportService::cancel((string) $request->params['token'], (int) $request->accountId);
        }

        return Response::redirect(app_url('species'));
    }
}
