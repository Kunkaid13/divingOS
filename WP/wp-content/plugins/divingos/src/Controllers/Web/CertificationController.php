<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Certifications\CertificationService;
use DivingOS\Modules\Media\MediaService;

final class CertificationController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $items = CertificationService::listForAccount($accountId);
        $items = array_map(static function (array $item) {
            $item['expiry_status'] = CertificationService::expiryStatusFor($item['expiry_date']);
            return $item;
        }, $items);

        return Response::view('certifications/index', [
            'title' => 'Certifications',
            'items' => $items,
            'chains' => CertificationService::progressionChains($accountId),
        ]);
    }

    public function create(Request $request): Response
    {
        return Response::view('certifications/create', [
            'title' => 'Add certification',
            'values' => [],
            'agencies' => CertificationService::AGENCIES,
            'previousOptions' => CertificationService::candidatesForPrevious((int) $request->accountId),
        ]);
    }

    public function store(Request $request): Response
    {
        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('certifications/create'));
        }

        try {
            $item = CertificationService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('certifications/create', [
                'title' => 'Add certification',
                'values' => $request->all(),
                'agencies' => CertificationService::AGENCIES,
                'previousOptions' => CertificationService::candidatesForPrevious((int) $request->accountId),
                'error' => $e->getMessage(),
            ]);
        }

        return Response::redirect(app_url('certifications/' . $item['id']));
    }

    public function show(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $item = CertificationService::find((int) $request->params['id'], $accountId);
        if ($item === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('certifications/show', [
            'title' => $item['name'],
            'item' => $item,
            'expiryStatus' => CertificationService::expiryStatusFor($item['expiry_date']),
            'previous' => $item['previous_certification_id'] !== null ? CertificationService::find((int) $item['previous_certification_id'], $accountId) : null,
            'media' => MediaService::listForAccount($accountId, 'certification', (int) $item['id']),
        ]);
    }

    public function edit(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $item = CertificationService::find((int) $request->params['id'], $accountId);
        if ($item === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('certifications/edit', [
            'title' => 'Edit certification',
            'itemId' => $item['id'],
            'values' => $item,
            'agencies' => CertificationService::AGENCIES,
            'previousOptions' => CertificationService::candidatesForPrevious($accountId, (int) $item['id']),
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('certifications/' . $id . '/edit'));
        }

        try {
            $item = CertificationService::update($id, (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('certifications/edit', [
                'title' => 'Edit certification',
                'itemId' => $id,
                'values' => $request->all(),
                'agencies' => CertificationService::AGENCIES,
                'previousOptions' => CertificationService::candidatesForPrevious((int) $request->accountId, $id),
                'error' => $e->getMessage(),
            ]);
        }

        if ($item === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::redirect(app_url('certifications/' . $id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (Csrf::verify($request->input('_csrf'))) {
            CertificationService::delete($id, (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('certifications'));
    }
}
