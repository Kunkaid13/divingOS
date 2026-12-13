<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Services\Maps\MapProvider;

final class MapController
{
    public function index(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $provider = MapProvider::current();

        return Response::view('maps/index', [
            'title' => 'Map',
            'sites' => DiveSiteService::sitesForMap($accountId),
            'stats' => DiveSiteService::statsForAccount($accountId),
            'tileUrlTemplate' => $provider->tileUrlTemplate(),
            'attribution' => $provider->attribution(),
            'maxZoom' => $provider->maxZoom(),
        ]);
    }
}
