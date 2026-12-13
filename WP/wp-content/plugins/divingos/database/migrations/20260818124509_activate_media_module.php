<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class ActivateMediaModule extends AbstractMigration
{
    public function change(): void
    {
        $this->execute("UPDATE modules SET status = 'active', updated_at = NOW() WHERE `key` = 'media.storage'");
    }
}
