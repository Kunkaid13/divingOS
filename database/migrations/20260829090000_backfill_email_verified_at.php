<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Login now requires a verified email (AuthService::login()) now that real
 * SMTP delivery exists — previously verification was sent but never
 * enforced. Every account created *before* this rule existed is
 * grandfathered in as verified (backdated to its own created_at, not "now")
 * so nobody who already had a working login — including every real
 * imported/seeded account — gets locked out by a rule that didn't exist
 * when they signed up. Only accounts registered from this point forward go
 * through the real send-link/click-link/verify flow.
 */
final class BackfillEmailVerifiedAt extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL');
    }

    public function down(): void
    {
        // Deliberately not reversible — we can't distinguish "was genuinely
        // verified before this migration" from "backfilled by it" after the
        // fact, and un-verifying real accounts on a rollback would lock
        // people out. A rollback of this migration is a no-op by design.
    }
}
