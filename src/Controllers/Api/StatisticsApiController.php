<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Api;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Statistics\StatisticsService;

final class StatisticsApiController
{
    public function index(Request $request): Response
    {
        return Response::json(['data' => StatisticsService::overview((int) $request->accountId, $request->user['measurement_system'])]);
    }
}
