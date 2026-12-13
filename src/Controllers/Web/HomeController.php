<?php

declare(strict_types=1);

namespace DivingOS\Controllers\Web;

use DivingOS\Core\Accounts\AccountService;
use DivingOS\Core\Database\Connection;
use DivingOS\Core\Http\Request;
use DivingOS\Core\Http\Response;
use DivingOS\Core\Support\Units;
use DivingOS\Modules\Media\MediaService;
use DivingOS\Modules\Trips\TripAlbumService;

final class HomeController
{
    public function index(Request $request): Response
    {
        if ($request->isAuthenticated()) {
            return Response::redirect(app_url('dashboard'));
        }

        return Response::view('home/landing');
    }

    public function dashboard(Request $request): Response
    {
        $accountId = (int) $request->accountId;
        $system = (string) ($request->user['measurement_system'] ?? 'metric');
        $pdo = Connection::pdo();

        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS dives, MAX(max_depth_m) AS max_depth_m, COALESCE(SUM(duration_minutes), 0) AS minutes,
                    COUNT(DISTINCT COALESCE(CAST(dive_site_id AS CHAR), NULLIF(dive_site_name, \'\'))) AS sites
             FROM dives WHERE account_id = ?'
        );
        $stmt->execute([$accountId]);
        $totals = $stmt->fetch();

        $stmt = $pdo->prepare(
            "SELECT d.id, d.dive_number, d.dive_date, d.duration_minutes, d.max_depth_m, d.visibility_m,
                    COALESCE(ds.name, d.dive_site_name, 'Unnamed site') AS site_name, ds.country
             FROM dives d LEFT JOIN dive_sites ds ON ds.id = d.dive_site_id
             WHERE d.account_id = ? ORDER BY d.dive_date DESC, d.start_time DESC, d.id DESC LIMIT 1"
        );
        $stmt->execute([$accountId]);
        $latestDive = $stmt->fetch() ?: null;
        $latestDivePhoto = $latestDive ? (MediaService::coverImages($accountId, 'dive', [(int) $latestDive['id']])[(int) $latestDive['id']] ?? null) : null;

        // Next trip that hasn't finished yet (soonest first), else the most recent one.
        $stmt = $pdo->prepare(
            "SELECT * FROM trips WHERE account_id = ? AND status NOT IN ('Cancelled')
             ORDER BY (end_date IS NOT NULL AND end_date < CURDATE()) ASC, (start_date IS NULL) ASC, start_date ASC, id DESC LIMIT 1"
        );
        $stmt->execute([$accountId]);
        $trip = $stmt->fetch() ?: null;
        $tripPhoto = $trip ? TripAlbumService::heroImage((int) $trip['id'], $accountId) : null;

        // Dives per month for the chosen year (defaults to the latest year with dives).
        $stmt = $pdo->prepare('SELECT DISTINCT YEAR(dive_date) AS y FROM dives WHERE account_id = ? AND dive_date IS NOT NULL ORDER BY y DESC');
        $stmt->execute([$accountId]);
        $years = array_map('intval', array_column($stmt->fetchAll(), 'y'));
        $year = (int) $request->query('year', 0);
        if (!in_array($year, $years, true)) {
            $year = $years[0] ?? (int) date('Y');
        }
        $stmt = $pdo->prepare('SELECT MONTH(dive_date) AS m, COUNT(*) AS c FROM dives WHERE account_id = ? AND YEAR(dive_date) = ? GROUP BY MONTH(dive_date)');
        $stmt->execute([$accountId, $year]);
        $perMonth = array_fill(1, 12, 0);
        foreach ($stmt->fetchAll() as $row) {
            $perMonth[(int) $row['m']] = (int) $row['c'];
        }

        return Response::view('home/dashboard', [
            'title' => 'Dashboard',
            'account' => AccountService::getPrimaryAccountForUser((int) $request->user['id']),
            'totals' => [
                'dives' => (int) $totals['dives'],
                'max_depth' => Units::depthToDisplay($totals['max_depth_m'] !== null ? (float) $totals['max_depth_m'] : null, $system),
                'minutes' => (int) $totals['minutes'],
                'sites' => (int) $totals['sites'],
            ],
            'depthLabel' => Units::depthLabel($system),
            'latestDive' => $latestDive,
            'latestDiveDepth' => $latestDive && $latestDive['max_depth_m'] !== null ? Units::depthToDisplay((float) $latestDive['max_depth_m'], $system) : null,
            'latestDiveVisibility' => $latestDive && $latestDive['visibility_m'] !== null ? Units::depthToDisplay((float) $latestDive['visibility_m'], $system) : null,
            'latestDivePhoto' => $latestDivePhoto,
            'trip' => $trip,
            'tripPhoto' => $tripPhoto['id'] ?? null,
            'years' => $years,
            'year' => $year,
            'perMonth' => $perMonth,
        ]);
    }
}
