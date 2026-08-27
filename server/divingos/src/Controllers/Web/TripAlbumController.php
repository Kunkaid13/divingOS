<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Trips\TripAlbumService;

/**
 * Trip Album (albem_spec.md). A read-only presentation layer — see
 * TripAlbumService for the data-aggregation rules. Built out phase by
 * phase per the spec's own recommended order; this controller stays a
 * single action throughout since the album is one page, not a resource.
 */
final class TripAlbumController
{
    public function show(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $tripId = (int) $request->params['id'];

        // §31 AlbumPrivacySettings — a viewer opts in per-view via the
        // screen-only toggle form at the top of the page; every flag
        // defaults false (query param absent = "0") so a bare album link
        // never exposes sensitive detail unless someone deliberately asks.
        $privacy = [
            'showInsuranceDetails' => $request->query('show_insurance') === '1',
            'showEmergencyDetails' => $request->query('show_emergency') === '1',
            'showTravelDocumentDetails' => $request->query('show_docs') === '1',
        ];

        $album = TripAlbumService::build($tripId, $accountId, $request->user, $privacy);
        if ($album === null) {
            return Response::view('errors/404', [], 'layouts/app', 404);
        }

        return Response::view('trips/album', array_merge($album, [
            'title' => $album['trip']['name'] . ' — Expedition Album',
        ]), 'layouts/album');
    }
}
