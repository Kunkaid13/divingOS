# divingOS

A modular, API-first web platform for scuba divers — see
[`scuba_diving_platform_developer_brief.md`](scuba_diving_platform_developer_brief.md)
for the full product brief. Built with vanilla **HTML/CSS/JS + PHP + MySQL**
on XAMPP — no framework, a handful of small Composer libraries for
routing/migrations/JWT/logging/config.

**Status:** Stage 1 — Platform Core (auth, accounts, roles/permissions,
module framework, feature flags, media/notifications/audit/search/mail
foundations, admin backend shell). Domain modules (dive logging, trips,
equipment, etc.) ship one stage at a time.

## Requirements

- XAMPP (Apache + MySQL/MariaDB + PHP). Developed against PHP 8.0.7 /
  MariaDB 10.4.19 — the versions bundled with this machine's XAMPP install.
- [Composer](https://getcomposer.org). If it's not installed globally, this
  repo already has a local `composer.phar` (`php composer.phar ...`).

## Setup

```bash
# 1. Install dependencies
php composer.phar install

# 2. Configure environment
cp .env.example .env
# edit .env if your DB credentials differ from XAMPP defaults (root / no password)

# 3. Create the database (once)
mysql -u root -e "CREATE DATABASE IF NOT EXISTS divingos CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 4. Run migrations + seed reference data (roles, module manifest, feature flags)
php vendor/bin/phinx migrate
php vendor/bin/phinx seed:run

# 5. Run tests
php vendor/bin/phpunit
```

Then visit **http://localhost/divingOS/public/** (Apache serving from
`htdocs/divingOS` directly — no vhost needed; the app is base-path aware,
see `app_url()` in `src/Core/Support/helpers.php`).

To reach the admin backend (`/admin`), promote a user manually (no UI for
this yet — it's a bootstrapping step, not a missing feature):

```sql
UPDATE users SET is_platform_admin = 1 WHERE email = 'you@example.com';
```

Local dev doesn't send real email — registration/password-reset links are
written to `storage/logs/mail.log` instead (`Core\Mail\LogMailer`).

## Project layout

```
public/            Web root: front controller (index.php), .htaccess, assets/
src/Core/           Platform core: Auth, Accounts, Permissions, Modules,
                     Media, Notifications, Audit, Mail, Search, Http, Database
src/Controllers/    Web (server-rendered) and Api (/api/v1 JSON) controllers
src/Admin/           Admin backend controllers
src/Views/            PHP templates (layouts/, auth/, home/, profile/, admin/)
routes/                web.php, api.php — route tables
config/                 app.php, database.php, modules.php (module manifest)
database/migrations/     Phinx migrations
database/seeds/            Phinx seeders (roles, modules, feature flags)
storage/                     media/ (Flysystem local disk), logs/
tests/                         PHPUnit
```

See the brief's §5 module list and §28 build stages for what's still ahead.
