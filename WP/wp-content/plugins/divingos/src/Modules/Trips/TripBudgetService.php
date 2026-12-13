<?php

declare(strict_types=1);

namespace DivingOS\Modules\Trips;

use DivingOS\Core\Database\Connection;

/**
 * Budget & Savings Plan (planning-template section 8). "Planned" per
 * category lives in trip_budget_categories; "Actual" is SUM(trip_costs)
 * for that category — never duplicated, so the two can never drift apart
 * from being edited independently. Savings-plan figures (remaining,
 * monthly target, % funded, milestones) are computed live from
 * trips.current_savings + the planned total + trips.start_date, not stored,
 * matching the app's "compute, don't store" convention throughout.
 */
final class TripBudgetService
{
    public const SAVINGS_MILESTONES = [25, 50, 75, 100];

    public static function listCategories(int $tripId): array
    {
        $stmt = Connection::pdo()->prepare('SELECT * FROM trip_budget_categories WHERE trip_id = ? ORDER BY id ASC');
        $stmt->execute([$tripId]);

        return $stmt->fetchAll();
    }

    /**
     * Planned vs. Actual per category (the template's cost table), plus a
     * totals row. Every category from TripService::COST_CATEGORIES is
     * included even with no planned figure and no spending yet, so the
     * table always shows the full budget shape.
     */
    public static function summary(int $tripId, int $accountId): array
    {
        $pdo = Connection::pdo();

        $planned = $pdo->prepare('SELECT category, planned_amount FROM trip_budget_categories WHERE trip_id = ?');
        $planned->execute([$tripId]);
        $plannedByCategory = [];
        foreach ($planned->fetchAll() as $row) {
            $plannedByCategory[$row['category']] = (float) $row['planned_amount'];
        }

        $actual = $pdo->prepare('SELECT category, COALESCE(SUM(amount), 0) AS total FROM trip_costs WHERE trip_id = ? AND account_id = ? GROUP BY category');
        $actual->execute([$tripId, $accountId]);
        $actualByCategory = [];
        foreach ($actual->fetchAll() as $row) {
            $actualByCategory[$row['category']] = (float) $row['total'];
        }

        $rows = [];
        $totalPlanned = 0.0;
        $totalActual = 0.0;
        foreach (TripService::COST_CATEGORIES as $category) {
            $p = $plannedByCategory[$category] ?? 0.0;
            $a = $actualByCategory[$category] ?? 0.0;
            $rows[] = [
                'category' => $category,
                'planned' => $p,
                'actual' => $a,
                'difference' => $a - $p,
            ];
            $totalPlanned += $p;
            $totalActual += $a;
        }

        return [
            'rows' => $rows,
            'total_planned' => $totalPlanned,
            'total_actual' => $totalActual,
            'total_difference' => $totalActual - $totalPlanned,
        ];
    }

    public static function setCategory(int $tripId, int $accountId, string $category, $plannedAmount): ?array
    {
        if (!in_array($category, TripService::COST_CATEGORIES, true)) {
            throw new \InvalidArgumentException('Unknown budget category.');
        }
        $amount = (float) $plannedAmount;
        if ($amount < 0) {
            throw new \InvalidArgumentException('Planned amount cannot be negative.');
        }
        if (TripService::find($tripId, $accountId) === null) {
            return null;
        }

        $pdo = Connection::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO trip_budget_categories (trip_id, category, planned_amount, created_at) VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE planned_amount = VALUES(planned_amount)'
        );
        $stmt->execute([$tripId, $category, $amount]);

        $find = $pdo->prepare('SELECT * FROM trip_budget_categories WHERE trip_id = ? AND category = ?');
        $find->execute([$tripId, $category]);

        return $find->fetch() ?: null;
    }

    public static function deleteCategory(int $id, int $tripId): bool
    {
        $stmt = Connection::pdo()->prepare('DELETE FROM trip_budget_categories WHERE id = ? AND trip_id = ?');
        $stmt->execute([$id, $tripId]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Savings plan: total cost (planned budget total, falling back to
     * actual spend if nothing's been planned yet), how much is saved,
     * how much remains, how much needs to be saved per month to hit the
     * trip's start date, and which of the 25/50/75/100% milestones are
     * reached — all derived, nothing stored beyond current_savings itself.
     */
    public static function savingsPlan(array $trip, int $accountId): array
    {
        $budget = self::summary((int) $trip['id'], $accountId);
        $totalCost = $budget['total_planned'] > 0 ? $budget['total_planned'] : $budget['total_actual'];
        $currentSavings = (float) ($trip['current_savings'] ?? 0);
        $remaining = max(0.0, $totalCost - $currentSavings);
        $percentFunded = $totalCost > 0 ? min(100.0, round($currentSavings / $totalCost * 100, 1)) : 0.0;

        $monthlySavingsNeeded = null;
        if (!empty($trip['start_date']) && $remaining > 0) {
            $today = new \DateTimeImmutable('today');
            $start = new \DateTimeImmutable((string) $trip['start_date']);
            if ($start > $today) {
                $daysLeft = $today->diff($start)->days;
                $monthsLeft = max(1, (int) ceil($daysLeft / 30));
                $monthlySavingsNeeded = round($remaining / $monthsLeft, 2);
            }
        }

        $milestones = [];
        foreach (self::SAVINGS_MILESTONES as $milestone) {
            $milestones[] = ['percent' => $milestone, 'reached' => $percentFunded >= $milestone];
        }

        return [
            'total_cost' => $totalCost,
            'current_savings' => $currentSavings,
            'remaining' => $remaining,
            'percent_funded' => $percentFunded,
            'monthly_savings_needed' => $monthlySavingsNeeded,
            'milestones' => $milestones,
        ];
    }
}
