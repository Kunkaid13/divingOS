<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Auth\Csrf;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\BucketList\BucketListService;
use DivingOS\Modules\DiveLog\DiveService;
use DivingOS\Modules\DiveSites\DiveSiteService;

final class BucketListController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;

        return Response::view('bucket-list/index', [
            'title' => 'Bucket List',
            'items' => BucketListService::listForAccount($accountId),
            'statusCounts' => BucketListService::statusCounts($accountId),
            'categories' => BucketListService::CATEGORIES,
            'priorities' => BucketListService::PRIORITIES,
            'diveSites' => DiveSiteService::listForAccount($accountId),
            'dives' => DiveService::listForAccount($accountId, 200),
        ]);
    }

    public function store(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            try {
                BucketListService::create((int) $request->accountId, (int) $request->user['id'], $request->all());
            } catch (\InvalidArgumentException $e) {
                return Response::redirect(app_url('bucket-list') . '?item_error=' . urlencode($e->getMessage()));
            }
        }

        return Response::redirect(app_url('bucket-list'));
    }

    public function edit(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $item = BucketListService::find((int) $request->params['id'], $accountId);
        if ($item === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('bucket-list/edit', [
            'title' => 'Edit bucket list item',
            'itemId' => $item['id'],
            'values' => $item,
            'categories' => BucketListService::CATEGORIES,
            'priorities' => BucketListService::PRIORITIES,
            'diveSites' => DiveSiteService::listForAccount($accountId),
        ]);
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->params['id'];

        if (!Csrf::verify($request->input('_csrf'))) {
            return Response::redirect(app_url('bucket-list/' . $id . '/edit'));
        }

        try {
            $item = BucketListService::update($id, (int) $request->accountId, (int) $request->user['id'], $request->all());
        } catch (\InvalidArgumentException $e) {
            return Response::view('bucket-list/edit', [
                'title' => 'Edit bucket list item',
                'itemId' => $id,
                'values' => $request->all(),
                'categories' => BucketListService::CATEGORIES,
                'priorities' => BucketListService::PRIORITIES,
                'diveSites' => DiveSiteService::listForAccount((int) $request->accountId),
                'error' => $e->getMessage(),
            ]);
        }

        if ($item === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::redirect(app_url('bucket-list'));
    }

    public function markDone(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            $diveId = $request->input('linked_dive_id');
            BucketListService::markDone(
                (int) $request->params['id'],
                (int) $request->accountId,
                (int) $request->user['id'],
                $diveId !== null && $diveId !== '' ? (int) $diveId : null
            );
        }

        return Response::redirect(app_url('bucket-list'));
    }

    public function markPlanned(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            BucketListService::markPlanned((int) $request->params['id'], (int) $request->accountId);
        }

        return Response::redirect(app_url('bucket-list'));
    }

    public function reopen(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            BucketListService::reopen((int) $request->params['id'], (int) $request->accountId);
        }

        return Response::redirect(app_url('bucket-list'));
    }

    public function destroy(Request $request): Response
    {
        if (Csrf::verify($request->input('_csrf'))) {
            BucketListService::delete((int) $request->params['id'], (int) $request->accountId, (int) $request->user['id']);
        }

        return Response::redirect(app_url('bucket-list'));
    }
}
