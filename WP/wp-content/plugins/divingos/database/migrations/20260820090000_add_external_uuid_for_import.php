<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddExternalUuidForImport extends AbstractMigration
{
    public function change(): void
    {
        // Lets a dive-computer/logbook-app import (brief §23's "device
        // adapters, raw import, normalisation to the standard dive model" —
        // dive_computer_raw_imports/dives.source/raw_import_id were already
        // schema-ready for this since Stage 2) be safely re-run: a dive or
        // site already imported once (matched by the source app's own
        // UUID) is skipped rather than duplicated.
        $this->table('dives')
            ->addColumn('external_uuid', 'string', ['limit' => 64, 'null' => true, 'after' => 'raw_import_id'])
            ->addIndex(['account_id', 'external_uuid'], ['unique' => true, 'name' => 'idx_dives_account_external_uuid'])
            ->update();

        $this->table('dive_sites')
            ->addColumn('external_uuid', 'string', ['limit' => 64, 'null' => true, 'after' => 'notes'])
            ->addIndex(['account_id', 'external_uuid'], ['unique' => true, 'name' => 'idx_sites_account_external_uuid'])
            ->update();
    }
}
