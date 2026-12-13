<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateConditionsCacheTable extends AbstractMigration
{
    public function change(): void
    {
        // Weather/Tides (brief §17) call out to external, replaceable
        // providers (see src/Services/Weather and src/Services/Tides) — this
        // table just avoids hammering a provider on every page view of the
        // same site/date, not a general-purpose cache. No account_id: the
        // same lat/lon+date returns the same public weather regardless of
        // who's asking, so it's safely shared across accounts.
        $cache = $this->table('conditions_cache', ['id' => 'id', 'signed' => false]);
        $cache
            ->addColumn('cache_key', 'string', ['limit' => 64])
            ->addColumn('type', 'string', ['limit' => 10])
            ->addColumn('payload', 'text')
            ->addColumn('fetched_at', 'datetime')
            ->addColumn('expires_at', 'datetime')
            ->addIndex(['cache_key'], ['unique' => true])
            ->create();

        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` IN ('weather', 'tides')");
    }
}
