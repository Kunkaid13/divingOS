<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\DiveSites\DiveSiteService;
use DivingOS\Services\Maps\MapProvider;

final class MapApiController
{
    public function sites(Request $request): Response
    {
        $provider = MapProvider::current();

        return Response::json([
            'sites' => DiveSiteService::sitesForMap((int) $request->accountId),
            'tile_url_template' => $provider->tileUrlTemplate(),
            'attribution' => $provider->attribution(),
            'max_zoom' => $provider->maxZoom(),
        ]);
    }
}
