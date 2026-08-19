<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class ActivateStatisticsModule extends AbstractMigration
{
    public function change(): void
    {
        // Stage 11 (brief §18) — every figure is computed live from
        // existing tables (StatisticsService), no new schema needed.
        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` = 'statistics'");
    }
}
