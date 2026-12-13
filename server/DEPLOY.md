# Deploying divingOS to Domains SA (cPanel)

This folder has two pieces, uploaded to two different places, so that
**www.divingos.co.za/** works as the home page directly — no
`/divingos/public/` or any other subfolder in the URL:

- **`for-public_html/`** — its *contents* (not the folder itself) go
  directly into `public_html/`. This is the only part of the app Apache
  ever serves.
- **`divingos/`** — uploaded as a whole folder, but as a **sibling** of
  `public_html/` (i.e. straight into your account's home directory, next
  to `public_html/`, not inside it). This holds everything else — the
  actual application code, `vendor/`, `.env`, `storage/`. Because it sits
  outside `public_html/`, Apache can never serve any of it directly no
  matter what's requested — that's real physical separation, not just an
  `.htaccess` rule hoping to catch every case.

`for-public_html/index.php` already knows to look one level up and across
into `divingos/` for everything it needs (`$appDir` near the top of the
file) — that's the one place this layout is encoded, already set for
exactly this structure. **Verified locally end-to-end** (login, session
persistence, static asset serving, redirect to dashboard) against this
exact two-folder layout before packaging it — not just reasoned through.

## 1. Confirm the database exists in cPanel

`divingos/.env` already has these filled in:

- Database: `divingos_divingos`
- User: `divingos_Diver`
- Password: `G!ltin50`

In cPanel → **MySQL® Databases**, confirm this database and user exist
and that the user is added to the database with **All Privileges**. If
they don't exist yet, create them with exactly these names/credentials.

## 2. Import the data

cPanel → **phpMyAdmin** → select the database → **Import** tab → choose
`divingos/database/divingos_export.sql` → Go.

> The export holds real account data, so it is **not in git**. It stays on the
> development PC at `server/divingos/database/divingos_export.sql`; copy it from
> there (or make a fresh one with phpMyAdmin → Export) before uploading.


This is a full dump of the real, already-migrated database — every
table, every row. You do **not** need to run any migrations separately;
the schema comes in with the data. (`divingos/database/migrations/` is
still included in case you add new features later and need to run a
fresh migration against production — nothing needs it right now.)

If the import errors on size limits, phpMyAdmin's default upload cap is
usually 50MB+ on cPanel, and this file is under 1MB, so that shouldn't
happen — but if it does, use **Import → "Import from a URL"** or ask your
host to raise `upload_max_filesize`/`post_max_size` for phpMyAdmin.

## 3. Upload the files

In cPanel **File Manager**:

1. Navigate to `public_html/`. Upload a zip of **`for-public_html/`'s
   contents** (`index.php`, `assets/`, `.htaccess` — zip those three
   items directly, not the `for-public_html` folder itself) and
   **Extract** it there, so you end up with `public_html/index.php`,
   `public_html/assets/`, `public_html/.htaccess`.
2. Navigate to your account's **home directory** (one level above
   `public_html/` — File Manager usually opens here by default, or
   there's a "Home" shortcut). Upload a zip of the whole `divingos/`
   folder and **Extract** it there, so you end up with
   `~/divingos/src/`, `~/divingos/vendor/`, `~/divingos/.env`, etc., as a
   sibling of `public_html/`.

Zipping locally first and extracting in File Manager is far faster than
uploading over FTP file-by-file, especially for `vendor/` (thousands of
small files).

## 4. Set storage permissions

`divingos/storage/media/`, `storage/imports/`, `storage/logs/`, and
`storage/sessions/` must be writable by the web server (Apache/LiteSpeed
user). In File Manager, right-click each folder → **Change Permissions**
→ `755` (or `775` if `755` isn't enough — cPanel hosts vary; start with
`755`).

`storage/sessions/` specifically matters for logging in at all: many
shared hosts restrict PHP's default session storage location
(`open_basedir`), which makes `session_start()` silently fail to persist
anything — every login then fails identically with no visible error,
since the CSRF check is entirely session-based. `index.php` already
points sessions at this folder instead of the system default; it just
needs to actually be writable.

## 5. `.env` is already filled in

`divingos/.env` already has the real database credentials (step 1) and
`APP_URL=https://www.divingos.co.za` for this layout. Nothing to edit
unless cPanel's actual database name/user end up different from what's
already in the file, in which case update `DB_DATABASE`/`DB_USERNAME`/
`DB_PASSWORD` there to match exactly.

The `APP_KEY` and `JWT_SECRET` in this file are **already freshly
generated random values**, different from the ones used in local
development — leave those as they are.

## 6. Check PHP version and extensions

cPanel → **MultiPHP Manager** (or **Select PHP Version**): set
**divingos.co.za** to **PHP 8.0 or higher**. Then confirm these
extensions are enabled (same screen, "Extensions" tab):

- `pdo_mysql` — required, the app won't connect to the database without it
- `pdo_sqlite` — required only for the DiveMate `.ddb` import feature
- `gd` — required for photo thumbnails
- `zip` — required for the import feature's zip handling
- `mbstring`, `fileinfo`, `json` — almost always on by default, worth a
  quick glance

## 7. Verify it works

Visit `https://www.divingos.co.za/` — no subfolder in the URL. You
should land on the login page, and every link/button on the site (built
from the same `APP_URL` config value) will point back to clean
`www.divingos.co.za/...` URLs automatically. Log in with your existing
account (the real password hash came across in the data import — no
password reset needed). Spend a minute clicking through a dive, a dive
site with a photo, and a Trip Album page — those exercise the database,
file storage, and computed logic all at once.

If you get a blank page or a generic error instead: `APP_DEBUG=false` is
intentionally hiding the real error from visitors — check
`divingos/storage/logs/app.log` (via File Manager) for what actually
happened, almost always a `.env` value or a missing PHP extension from
step 6.

### Still a totally blank white page?

`index.php` now checks for `divingos/vendor/autoload.php` before doing
anything else and prints a specific message naming the exact path it
looked for if that file isn't there — so a genuinely blank page (nothing
at all, not even that message) points at one of these instead:

1. **`mod_rewrite`/`.htaccess` isn't being applied.** Confirm
   `public_html/.htaccess` actually uploaded (dotfiles are sometimes
   hidden in File Manager — enable "Show Hidden Files" in Settings) and
   that PHP is actually enabled for the domain in **MultiPHP Manager**
   (step 6) — a domain accidentally left on "Inherit" or a very old PHP
   default can misbehave silently.
2. **A parse error from a PHP version mismatch.** If PHP is below 8.0 for
   this domain, the file can fail before any of the new error-handling
   code even runs (a syntax-level parse error can't be caught by a
   try/catch inside the same file). Double check step 6.
3. **File permissions.** `index.php` itself and the `divingos/` tree
   should be readable by the web server user — if File Manager's upload/
   extract left anything at `600` instead of the usual `644`/`755`, PHP
   can silently fail to read it.

If you still get nothing, visit the URL with `?` on the end changed
to something like `/does-not-exist` — a normal 404 page from the app
confirms PHP *is* running and it's routing-specific; a blank page either
way confirms it's a PHP-execution-level issue (1–3 above), not an app bug.

## Updating an already-live site

Steps 1–7 above are for the *first* deploy. Once the site is live with
real data, **never re-import `divingos_export.sql` again** — it's a
point-in-time snapshot from when it was generated, and importing it later
would overwrite every real dive/trip/friend/post with old data. From here
on, pushing out a code change (new files added to `divingos/` and
`for-public_html/`, same as before) plus, if there's a new file under
`divingos/database/migrations/`, running that migration against the live
database:

- **If your host gives you SSH/Terminal access**: `cd` into `divingos/`
  and run `php vendor/bin/phinx migrate -e production` (add an
  `production` environment block to `phinx.php` pointing at the same
  `.env` credentials if one doesn't already exist).
- **If not**: open the new migration file, read what it does (every
  migration in this project has a comment explaining its purpose), and
  run the equivalent SQL directly in phpMyAdmin's **SQL** tab against the
  live database. Two migrations are currently pending from this round:
  `20260828090000_create_social_friends_and_feed_tables.php` (creates
  `friendships`/`feed_posts`/`feed_post_likes`/`feed_post_comments` —
  copy its `addColumn`/`addForeignKey` calls into equivalent `CREATE
  TABLE` SQL, or just run it via Phinx if you have shell access) and
  `20260829090000_backfill_email_verified_at.php` (one line: `UPDATE
  users SET email_verified_at = created_at WHERE email_verified_at IS
  NULL` — safe to run directly in phpMyAdmin, no shell needed).

## What's in each folder

**`for-public_html/`** (contents → `public_html/`):
- `index.php` — the front controller, already pointed at `../divingos/`
- `assets/` — CSS/JS, served directly by Apache
- `.htaccess` — routes everything else through `index.php`

**`divingos/`** (whole folder → sibling of `public_html/`):
- `src/`, `routes/`, `config/`, `vendor/`, `composer.json`,
  `composer.lock`, `phinx.php` — the application itself
- `.env` — already filled in (steps 1 & 5)
- `database/migrations/`, `database/seeds/` — kept for future changes
- `database/divingos_export.sql` — the real data export (step 2)
- `storage/media/`, `storage/imports/` — the real uploaded files
  (photos, signatures) copied across, not just referenced
- `storage/logs/`, `storage/sessions/` — start empty; see step 4
- `.htaccess` — a no-op safety net, not load-bearing (this folder is
  outside `public_html/`, so Apache can't reach it regardless)

## Not included (intentionally)

`tests/`, `.git/`, `composer.phar`, `phpunit.xml`, the project's planning/
design docs, and the local dev `.env` — none of these are needed to run
the app, and the local dev `.env` specifically should never go to a
public host (it has local DB credentials with no password).
