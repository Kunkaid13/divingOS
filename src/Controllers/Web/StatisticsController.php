<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Modules\Statistics\StatisticsService;

final class StatisticsController
{
    public function index(Request $request): Response
    {
        return Response::view('statistics/index', [
            'title' => 'Statistics',
            'stats' => StatisticsService::overview((int) $request->accountId, $request->user['measurement_system']),
        ]);
    }
}
