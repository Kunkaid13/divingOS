# divingOS for WordPress

The divingOS app packaged as a WordPress plugin, plus a companion **divingOS theme**
(`wp-content/themes/divingos`).

## How it works

| Concern | Standalone app | WordPress plugin |
|---|---|---|
| URL | `/divingOS/public/...` | `home_url('/app/...')` (path configurable in **Settings → divingOS**) |
| Routing | `public/index.php` → `Router` | Rewrite rule `^app/...` → `App::maybeHandle()` (on `template_redirect`) → the **same** `routes/web.php` + `routes/api.php` |
| Users / login | own `users` table, sessions | **WordPress users.** Each WP user gets a linked divingOS user + personal account on first visit (`users.wp_user_id`). Existing divingOS users with the same email are adopted. WP administrators become platform admins. |
| Login / register / reset / verify | divingOS screens | Redirected to `wp-login.php` (styled by the theme). Members land on `/app/dashboard` after login. |
| CSRF | `$_SESSION` token | WordPress nonces (`Csrf::useHandlers`) |
| API auth | session cookie or JWT | WP login cookie (same-origin writes only) or JWT from `POST /app/api/v1/auth/login` (checks WP credentials) |
| Database | `.env` `DB_*` | WordPress's database by default; override with `DIVINGOS_DB_HOST/NAME/USER/PASSWORD` in `wp-config.php` |
| Migrations | `vendor/bin/phinx migrate` | Run on activation, or **Settings → divingOS → Run migrations** (an admin notice appears when a plugin update ships new ones) |
| Storage | `storage/` | `wp-content/uploads/divingos/` (blocked from direct web access; media is streamed through the app) |
| Mail | log / SMTP | `wp_mail()` — use any WP SMTP plugin |
| Layout | `layouts/app` | The active theme's `header.php`/`footer.php` when it declares `add_theme_support('divingos')`; otherwise the app's own standalone layout |

### Folder layout

```
divingos.php          plugin bootstrap
includes/             WordPress bridge (DivingOS\WordPress\*) + template API (functions.php)
templates/            layout-theme.php — wraps app pages in the theme
database-wp/          WordPress-only migrations (wp_user_id link)
src/ config/ routes/  ┐
database/ assets/     ┘ MIRRORED from the main app — do not edit here
vendor/               composer install --no-dev
```

## Editing the app

`src/`, `config/`, `routes/`, `database/` and `assets/` are copies. Change the main app,
then re-sync from the repo root:

```
php tools/sync-wp-plugin.php
```

This also refreshes the theme's fallback `base.css`/`app.js`. If composer dependencies
changed, run `php composer.phar install --no-dev` in this folder. After adding migrations,
run them from **Settings → divingOS**.

The app code has small host-platform seams the plugin uses (they're no-ops in the
standalone app): `Config::set()`, `storage_path()`, `app.asset_url`/`app.asset_path`,
`Csrf::useHandlers()`, `AuthContext::setUserResolver()`, `Mailer::swap()`,
`View::override()`, `AuthService::userById()`.

## Theme template API

Guard with `function_exists('divingos_url')` so a theme keeps working without the plugin.

- `divingos_url('dives/create')`: absolute URL inside the app
- `divingos_is_app()`: rendering an app page?
- `divingos_nav_groups()`: the app's grouped nav (filter: `divingos_nav_groups`)
- `divingos_is_platform_admin()`
- Filter `divingos_use_theme_layout` (bool): force the theme or the standalone layout

## Deploying

1. Build the packages from the repo root with `php tools/sync-wp-plugin.php && php tools/build-wp-zips.php`,
   then upload `dist/divingos-theme.zip` (Appearance → Themes → Add New → Upload Theme) and
   `dist/divingos-plugin.zip` (Plugins → Add New → Upload Plugin). Or copy both folders over FTP.
2. Activate the theme, then the plugin. Activation creates the tables, seeds modules/roles/species,
   creates `uploads/divingos/`, and switches to pretty permalinks if they were plain.
3. **Settings → General → "Anyone can register"** controls public sign-up.
4. Check **Settings → divingOS**. Every status row should be green.

Requires PHP 8.0+, MySQL/MariaDB reachable by host:port (socket-only `DB_HOST` values aren't
supported by the app's PDO connection).
