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
        $accountId = (int) $request->accountId;
        $system = $request->user['measurement_system'];

        // Max depth of the last 80 dives, oldest first, for the depth progression chart.
        $stmt = \DivingOS\Core\Database\Connection::pdo()->prepare(
            'SELECT dive_date, max_depth_m FROM (
                 SELECT id, dive_date, max_depth_m FROM dives
                 WHERE account_id = ? AND max_depth_m IS NOT NULL
                 ORDER BY dive_date DESC, id DESC LIMIT 80
             ) recent ORDER BY dive_date ASC, id ASC'
        );
        $stmt->execute([$accountId]);
        $depths = array_map(static fn (array $r) => [
            'date' => $r['dive_date'],
            'depth' => \DivingOS\Core\Support\Units::depthToDisplay((float) $r['max_depth_m'], $system),
        ], $stmt->fetchAll());

        return Response::view('statistics/index', [
            'title' => 'Progress',
            'stats' => StatisticsService::overview($accountId, $system),
            'depths' => $depths,
        ]);
    }
}
