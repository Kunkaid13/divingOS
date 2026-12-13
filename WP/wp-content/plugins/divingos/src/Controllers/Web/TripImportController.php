<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Trips\TripImportService;
use DivingOS\Modules\Trips\TripService;

final class TripImportController
{
    private const PARTS = ['details', 'destinations', 'sites', 'accommodation', 'budget', 'gear', 'packing', 'checklist'];

    public function show(Request $request): Response
    {
        return $this->form($request);
    }

    public function template(Request $request): Response
    {
        return Response::file(TripImportService::templateText(), 'text/markdown; charset=utf-8', 'divingos-trip-planning-template.md', false);
    }

    public function upload(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('trips/import'));
        }

        $files = $request->files('import_file');
        $pasted = trim((string) $request->input('pasted'));
        try {
            if ($files !== []) {
                $file = $files[0];
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    throw new \InvalidArgumentException('The file did not upload. Try again.');
                }
                $token = TripImportService::stage((int) $request->accountId, basename((string) $file['name']), (string) file_get_contents($file['tmp_name']));
            } elseif ($pasted !== '') {
                $token = TripImportService::stage((int) $request->accountId, 'Pasted plan', $pasted);
            } else {
                throw new \InvalidArgumentException('Paste your filled-in template or choose a file.');
            }
        } catch (\InvalidArgumentException $e) {
            return $this->form($request, $e->getMessage(), $pasted);
        }

        $trip = (int) $request->input('trip_id');

        return Response::redirect(app_url('trips/import/' . $token) . ($trip > 0 ? '?trip=' . $trip : ''));
    }

    public function preview(Request $request): Response
    {
        $preview = TripImportService::preview((string) $request->params['token'], (int) $request->accountId);
        if ($preview === null) {
            return $this->form($request, 'That import has expired. Paste or upload it again.');
        }

        return Response::view('trips/import/preview', [
            'title' => 'Review trip plan',
            'token' => (string) $request->params['token'],
            'preview' => $preview,
            'trips' => TripService::listForAccount((int) $request->accountId),
            'selectedTrip' => (int) ($request->query('trip', 0)),
        ]);
    }

    public function commit(Request $request): Response
    {
        $token = (string) $request->params['token'];
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('trips/import/' . $token));
        }

        $target = (string) $request->input('target');
        $tripId = ctype_digit($target) && (int) $target > 0 ? (int) $target : null;
        $parts = array_values(array_intersect(self::PARTS, (array) ($request->input('parts') ?? [])));

        try {
            $result = TripImportService::commit($token, (int) $request->accountId, (int) $request->user['id'], $tripId, $parts);
        } catch (\InvalidArgumentException $e) {
            return $this->form($request, $e->getMessage());
        }

        return Response::redirect(app_url('trips/' . $result['trip_id']) . '?' . http_build_query(['imported' => 1, 'created' => $result['created'] ? 1 : 0] + $result['added']));
    }

    public function cancel(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            TripImportService::cancel((string) $request->params['token'], (int) $request->accountId);
        }

        return Response::redirect(app_url('trips'));
    }

    private function form(Request $request, ?string $error = null, string $pasted = ''): Response
    {
        $tripId = (int) ($request->input('trip', $request->input('trip_id', 0)));
        $trip = $tripId > 0 ? TripService::find($tripId, (int) $request->accountId) : null;

        return Response::view('trips/import/upload', [
            'title' => 'Import a trip plan',
            'error' => $error,
            'pasted' => $pasted,
            'trip' => $trip,
        ]);
    }
}
