# Fulguleaf

Fulguleaf is a lightweight multilingual (currently French / English) blog CMS built as a server-rendered
Single Page Application shell using **Slim 4**, **FrankenPHP** (worker mode),
**SQLite** (default), **MariaDB** or **PostgreSQL**, **Mujs.js** partial navigation, **oat.ink**
themes, **Trix** rich text, **APCu**-cached translations, and a closure-table
category hierarchy with a hCaptcha-protected public comment form.

## Requirements

- PHP 8.5+ CLI with `pdo_sqlite`, `pdo_mysql` / `pdo_pgsql` (optional, depending
  on the database driver used), `mbstring`, `dom`,
  `curl`, and optionally `apcu` (translations fall back to plain PHP file loading
  with OPcache and per-request memoization when APCu is unavailable)
- Composer
- Docker (only for the FrankenPHP deployment; local tests do not need it)

## Setup

```bash
composer install
php bin/db-init.php sqlite
```

`bin/db-init.php` applies `config/schema.sqlite.sql` and `config/init.sqlite.sql`, creates
`storage/database.sqlite` and `storage/database.php` (mode `0600` in a `0700`
directory). Default seed data creates the admin user `admin` / `admin123`, the
`fr_FR`, `en_US` and `ar_MA` language files, sample categories and articles, and default
settings. Re-running `php bin/db-init.php sqlite` on an existing database is
refused unless `--force` is given (which reinitialises it).

### MariaDB

Create a database and user, set the connection fields in `storage/database.php`
(or from the admin Settings page), then apply the MariaDB scripts:

```bash
mysql -u fulguleaf -p fulguleaf < config/schema.mariadb.sql
mysql -u fulguleaf -p fulguleaf < config/init.mariadb.sql
```

Or run `php bin/db-init.php mariadb` after filling `storage/database.php`.
Switching back to SQLite is always possible by editing `storage/database.php`
(restore `'driver' => 'sqlite'`) even when MariaDB is unreachable.

### PostgreSQL

Create a database and user, set the connection fields in `storage/database.php`
(`'driver' => 'pgsql'`, port default `5432`; or via the admin Settings page),
then apply the PostgreSQL scripts:

```bash
psql -U fulguleaf -d fulguleaf < config/schema.psql.sql
psql -U fulguleaf -d fulguleaf < config/init.psql.sql
```

Or run `php bin/db-init.php pgsql` after filling `storage/database.php`.

All three engines store timestamps as BIGINT Unix seconds; ISO 8601 exists
only as an application-layer representation (display, sitemap, API output).

### Sub-folder installation (`BASE_URL`)

Set `BASE_URL` in `.env` to the URL path of the sub-folder (e.g.
`BASE_URL=/fulguleaf`, empty for domain root). Slim's `setBasePath()` routes
the prefixed requests, all generated links/assets are prefixed, and stored
content (rich text media) keeps site-relative `/media/...` paths. The same
value is editable in the admin panel under **Settings → General** (writes
`.env`, not the database). `Caddyfile`/`Caddyfile.test` use `handle_path` for
prefixed static assets; `.htaccess` provides an equivalent for optional
Apache setups. Restart the container after changing `BASE_URL` so Caddy and
the container environment reload it.

### Run locally (PHP built-in server)

```bash
php -d apc.enable_cli=1 -S 127.0.0.1:8080 -t public index.php
```

Open http://127.0.0.1:8080/ for the public site and
http://127.0.0.1:8080/admin/login for the admin panel (`admin` / `admin123`).
The document root is `public/`; `index.php` is the front controller and worker
entry, and PHP's built-in server serves `public/assets/*` directly.

### Run with Docker (FrankenPHP)

```bash
docker compose up --build
```

The image is based on `dunglas/frankenphp:alpine` with
`APP_ENV=test`. In test mode the container selects `Caddyfile.test` (classic,
non-worker mode) so template/PHP edits are visible without restarting a worker,
and any existing project file such as `GET /adminer.php` is served directly
from `index.php`. When `APP_ENV` is not `test` (for example `production`), it
selects `Caddyfile` and runs `/app/index.php` in FrankenPHP worker mode with
`match *`. A single `index.php` supports both modes by detecting
`FRANKENPHP_WORKER`. The default host port is `8088` (override with
`WEB_PORT=8080 docker compose up --build`). The project directory is mounted at
`/app` for live edits; run `composer dump-autoload -o` after changing
`composer.json`.

### Manage with Dockge (optional)

Dockge can manage this project directory as a Compose stack directly. For
example, run Dockge locally with the project's parent directory as the stacks
directory, then open the `fulguleaf` stack in the Dockge UI:

```bash
docker run -d --name dockge --restart unless-stopped -p 5001:5001 \
  -v /var/run/docker.sock:/var/run/docker.sock \
  -v /opt/dockge/data:/app/data \
  -v /path/to/projects:/path/to/projects \
  -e DOCKGE_STACKS_DIR=/path/to/projects \
  louislam/dockge:1
```

Click **Restart** in the stack view after changing `docker-compose.yml` or
rebuilding the image; `storage/` and `lang/` persist across restarts.

## Features

- **Public site:** Clean editorial design with a language selector, search, featured articles, category menus, article cards, pagination, breadcrumbs, and reusable alerts, cards, and forms. Includes a footer with an Admin link.
- **Content:** Create articles, static pages, categories, and downloadable files. Organize categories in nested levels, choose which articles and pages appear in the main menu, and set article publication dates. Includes a sitemap page and XML sitemap.
- **Admin:** Log in to manage content, languages, and site settings. Search, sort, and select items in the content lists; edit translations; preview and choose a theme; update the logo and header or footer content; and configure menus, mobile navigation, CAPTCHA, login, and the database. Items per page is chosen per view via the editable selector next to pagination (stored in the URL `per_page` GET parameter). Deleting a category also removes its subcategories and associated content.
- **Public SPA**: `/`, `/category/{slug}`, `/article/{slug}`, `/page/{slug}`,
  `/search`, `/sitemap`, `/downloads`; Mujs.js sends
  `X-Requested-With: XMLHttpRequest`, and the server returns `<title>` plus the
  `#app` fragment for those requests and the full shell otherwise. Failed
  fragment requests keep Mujs.js' native error fallback enabled.
- **Comments**: validation, server-side CAPTCHA verification (hCaptcha by
  default, `test` provider only when `APP_ENV=test`), fail-closed when
  unconfigured or the verification call fails.
- **i18n**: available languages are autodetected from `lang/*.php` files (the
  shipped files are `lang/fr_FR.php`, `lang/en_US.php` and `lang/ar_MA.php`;
  adding e.g. `lang/de_DE.php` makes German available automatically, and
  legacy short codes such as `?lang=fr` keep working as aliases). Each language file is
  editable from the admin panel, served through APCu when enabled (versioned keys so
  saves never stay stale) or plain PHP loading with OPcache otherwise, with
  `?lang=<code>` locale selection, a French default (or the first
  detected locale), fallback across detected locales then the key, and language
  dropdowns generated from the detected list (`language_name` in each file
  supplies its label).
- **Schema upgrades**: `Database::connect()` idempotently adds the Task-2
  `pages`/`downloads` tables, article `in_menu`/`published_at` columns, page
  `category_id` column and new
  default settings to existing SQLite/MariaDB/PostgreSQL databases; fresh installs still
  use the per-engine `config/schema.*.sql` and `config/init.*.sql` files.
- **Security**: authenticated admin routes, CSRF tokens on admin mutations,
  session ID regeneration, idle and absolute (24 h) expiration,
  `password_hash(PASSWORD_DEFAULT)`, login throttling (5 failures / 15 min lock),
  HTML escaping, full rich-text allow-list on save and render, write-only
  secrets, owner-only (`0600`/`0700`) storage files, upload validation and
  random stored filenames, production-safe errors. `APP_ENV` is a closed set
  (`production`, `development`, `test`); unset or unrecognised values behave as
  production.

## Project layout

- `index.php` — front controller / FrankenPHP worker entry
- `src/` — Slim app, controllers, repositories, services, sanitizer, captcha
- `templates/` — public and admin PHP templates
- `public/assets/` — vendored `mu.min.js`, `mu-setup.js`, `oat.min.css/.js`,
  `trix.js/.css`, plus `app.css` (theme/layout), `app.js` (live theme preview,
  dynamic language dropdowns, minimal submenu handling, native-navigation guard),
  `slug-autocomplete.js` (loaded on admin pages, active on new article/page/category forms),
  `trix-custom.js` (Trix toolbar/source/image/alignment customizations loaded only
  on editor pages), `oat-table.min.css` (oat-table extension CSS) and
  `oat-table-admin.js` (admin select-all/delete-all behavior)
- `config/` — SQL schema/seed scripts per engine (`schema.*.sql` / `init.*.sql` for SQLite, MariaDB and PostgreSQL; timestamps are BIGINT Unix seconds everywhere)
- `lang/` — editable language files
- `storage/` — runtime database/config/secrets/uploads/downloads (git-ignored, owner-only)
- `docker-compose.yml` (with inline Dockerfile build), `Caddyfile` — FrankenPHP deployment

## Credits

Thanks to the open-source projects that make this CMS possible:

- [FrankenPHP](https://frankenphp.dev/) — modern PHP application server and worker runtime
- [oat.ink](https://oat.ink/) — ultra-lightweight semantic CSS/JS UI framework
- [Slim Framework](https://www.slimframework.com/) — PHP micro-framework powering the backend
- [Trix](https://trix-editor.org/) — rich-text WYSIWYG editor
- [MuJS](https://mujs.org/) — lightweight frontend SPA/partial-navigation library
- [SQLite](https://www.sqlite.org/), [MariaDB](https://mariadb.org/) and
  [PostgreSQL](https://www.postgresql.org/) — database engines
- [hCaptcha](https://www.hcaptcha.com/) — CAPTCHA protection
