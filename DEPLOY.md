# Deploying divingOS to Domains SA (cPanel)

Everything in this `server/` folder is ready to upload as-is — it already
has production-shaped config (`.env`, `.htaccess`) instead of the local
XAMPP versions. You just need to fill in a few placeholder values and get
it onto the host. Follow this in order.

## 1. Create the database in cPanel

cPanel → **MySQL® Databases**:

1. Create a database (e.g. `divingos`). cPanel will prefix it with your
   account username, e.g. `cpaneluser_divingos` — that full prefixed name
   is what goes in `.env`, not just `divingos`.
2. Create a database user + password, and **Add User to Database** with
   **All Privileges**.
3. Note the three values: full DB name, username, password.

## 2. Import the data

cPanel → **phpMyAdmin** → select the new database → **Import** tab →
choose `database/divingos_export.sql` (in this folder) → Go.

> The export holds real account data, so it is **not in git**. It stays on the
> development PC at `server/divingos/database/divingos_export.sql`; copy it from
> there (or make a fresh one with phpMyAdmin → Export) before uploading.


This is a full dump of the real, already-migrated database — every table,
every row. You do **not** need to run any migrations separately; the
schema comes in with the data. (`database/migrations/` is still included
here in case you add new features later and need to run a fresh migration
against production — but nothing needs it right now.)

If the import errors on size limits, phpMyAdmin's default upload cap is
usually 50MB+ on cPanel, and this file is under 1MB, so that shouldn't
happen — but if it does, use cPanel's **MySQL® Databases → phpMyAdmin →
Import → "Import from a URL"** or ask your host to raise
`upload_max_filesize`/`post_max_size` for phpMyAdmin.

## 3. Upload the files

Upload the **entire contents** of this `server/` folder (not the folder
itself) via cPanel **File Manager** (zip it locally, upload the zip, then
"Extract" in File Manager — much faster than uploading thousands of files
over FTP one at a time) or via FTP/SFTP if your plan includes it.

**Where you put it depends on what your cPanel plan allows:**

### Option A — custom document root (recommended if available)

When you create the domain/subdomain in cPanel (**Domains** section), it
lets you choose a document root path. Set it to a `public/` subfolder
that is *not* directly under `public_html`, e.g.:

```
/home/cpaneluser/divingOS/public
```

Upload this whole `server/` folder's contents to `/home/cpaneluser/divingOS/`
(so `src/`, `vendor/`, `.env`, `config/`, etc. all sit as siblings of
`public/`, one level above the document root). This is the secure setup —
nothing except `public/`'s own contents (the front controller + static
assets) is ever web-reachable. The root `.htaccess` in this folder is not
needed in this setup (Apache never looks outside the document root) — you
can leave it there, it does nothing, or delete it.

### Option B — everything must go under public_html

If your plan only lets you serve from `public_html/` directly, upload
this whole folder as e.g. `public_html/divingOS/` and edit the root
`.htaccess` (the one at the top of this folder): replace
`SUBFOLDER_NAME` with `divingOS` (or whatever you actually named it) so
it reads:

```apache
RewriteCond %{REQUEST_URI} !^/divingOS/public/
```

Your site will then be reachable at `https://yourdomain.co.za/divingOS/public/`
unless you also set up a redirect — Option A avoids this entirely, so use
it if cPanel offers it.

## 4. Set storage permissions

`storage/media/`, `storage/imports/`, and `storage/logs/` must be
writable by the web server (Apache/LiteSpeed user). In File Manager,
right-click each folder → **Change Permissions** → `755` (or `775` if
`755` isn't enough — cPanel hosts vary; start with `755`).

## 5. Edit `.env`

Open `.env` in File Manager's code editor and replace every `CHANGE_ME`
placeholder:

- `APP_URL` — your real domain, with `https://` and (only if you used
  Option B) the `/divingOS/public` suffix.
- `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` — the values from step 1.

`DB_HOST=localhost` is already correct for cPanel MySQL — leave it.

The `APP_KEY` and `JWT_SECRET` in this file are **already freshly
generated random values**, different from the ones used in local
development — leave those as they are, don't reuse the local dev ones.

## 6. Check PHP version and extensions

cPanel → **MultiPHP Manager** (or **Select PHP Version**): set this
domain to **PHP 8.0 or higher**. Then confirm these extensions are
enabled (same screen, "Extensions" tab):

- `pdo_mysql` — required, the app won't connect to the database without it
- `pdo_sqlite` — required only for the DiveMate `.ddb` import feature
- `gd` — required for photo thumbnails
- `zip` — required for the import feature's zip handling
- `mbstring`, `fileinfo`, `json` — almost always on by default, worth a
  quick glance

## 7. Verify it works

Visit your domain. You should land on the login page. Log in with your
existing account (the real password hash came across in the data
import — no password reset needed). Spend a minute clicking through a
dive, a dive site with a photo, and a Trip Album page — those exercise
the database, file storage, and computed logic all at once.

If you get a blank page or a generic error instead: `APP_DEBUG=false` is
intentionally hiding the real error from visitors — check
`storage/logs/app.log` (via File Manager) for what actually happened,
almost always a `.env` value or a missing PHP extension from step 6.

## What's included in this folder

- `src/`, `public/`, `routes/`, `config/`, `vendor/`, `composer.json`,
  `composer.lock`, `phinx.php` — the application itself, unchanged from
  local except `.env`/`.htaccess` as described above.
- `database/migrations/`, `database/seeds/` — kept for future changes;
  not needed for this initial deploy since the SQL dump already has the
  fully-migrated schema.
- `database/divingos_export.sql` — the real data export (step 2).
- `storage/media/`, `storage/imports/` — the real uploaded files (photos,
  signatures, the original import staging data) copied across so
  existing media keeps working, not just the database rows referencing it.
- `storage/logs/` — empty, so production starts with a clean log.

## Not included (intentionally)

`tests/`, `.git/`, `composer.phar`, `phpunit.xml`, the project's planning/
design docs, and the local `.env` — none of these are needed to run the
app, and the local `.env` specifically should never go to a public host
(it has your local dev DB credentials with no password).
