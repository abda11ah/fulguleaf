# Pluxleaf

Pluxleaf is a lightweight multilingual (currently French / English) CMS built as a server-rendered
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
```

Then open `install.php` in your browser (e.g. `http://127.0.0.1:8088/install.php`
with Docker). The single-page installer (oat default theme) collects in fieldsets:
the database engine (SQLite by default, or MariaDB/PostgreSQL with host, port,
database, user and password) plus an optional table prefix (`db_prefix`, e.g.
`pl_`) so Pluxleaf can share one database with another project, the initial
admin account, environment (`app_env`: production or test), site title, theme and optional `base_url` sub-folder. If tables
with the chosen prefix already exist, a confirmation dialog offers to overwrite
all data, continue without (re)installing the tables, or cancel. One
server-side validator checks everything at
once; passwords have no length/complexity rules. On success it writes
`config.json` (project root, next to `index.php`, mode `0600`), applies
`schemas/schema.*.sql` + `schemas/init.*.sql`, creates your admin user, writes
`.install_done` (project root, next to `index.php`) and redirects to the homepage. There is no automatic
schema upgrade afterwards: future table/column changes are applied manually
from the SQL files. Once `.install_done` exists, `install.php` redirects to the
site and `index.php` redirects to the installer only while it is missing.

### `config.json`

The single runtime configuration file at the project root replaces the old
`Config.php` + `.env` and database connection file. It stores `site_name`,
`app_env` (`production` or `test`), `base_url`, path overrides (`paths`), session
lifetimes (`session`) and the active `database` connection (`driver`, `sqlite_path` for SQLite, or `host`/`port`/
`database`/`user`/`password` for MariaDB/PostgreSQL, plus `db_prefix`). Content
settings such as the theme, menus, logo, login throttling and CAPTCHA
provider/keys remain in the database `settings` table.

### MariaDB / PostgreSQL

Create the database and user first, then choose MariaDB (port `3306`) or
PostgreSQL (port `5432`) in the installer and fill in the connection fields.
Switching back to SQLite is always possible by editing `config.json`
(set `database.driver` to `sqlite` and `database.sqlite_path`) even when the
server is unreachable.

All three engines store timestamps as BIGINT Unix seconds; ISO 8601 exists
only as an application-layer representation (display, sitemap, API output).

### Sub-folder installation (`base_url`)

Set `base_url` in `config.json` to the URL path of the sub-folder (e.g.
`/pluxleaf`, empty for domain root). Slim's `setBasePath()` routes
the prefixed requests, all generated links/assets are prefixed, and stored
content (rich text media) keeps site-relative `/media/...` paths. The same
value is editable in the admin panel under **Settings → General** (writes
`config.json`, not the database). `Caddyfile`/`Caddyfile.test` fast-path root
`/assets/*`; prefixed assets are served by `index.php` using `base_url` from
`config.json` (no environment variables). `.htaccess` provides an equivalent
for optional Apache setups. Restart the container after changing `base_url`.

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

The image is based on `dunglas/frankenphp:alpine` and runs the stock
FrankenPHP command with `Caddyfile` (`/app/index.php` in worker mode with
`watch /app/**/*.php`, so PHP edits reload workers). `Config($root)` reads
`app_env` from `config.json` (no environment variables); with
`"app_env": "test"` debug mode is on and sub-folder project files are still
reachable through the `index.php` test branch. Existing project PHP files such
as `/adminer.php` are executed directly by Caddy (`php_server` `try_files
{path} index.php`), which also routes all unknown SPA URLs to `index.php`.
`Caddyfile.test` (classic non-worker mode with Xdebug) remains available for manual
`frankenphp run --config /etc/frankenphp/Caddyfile.test --adapter caddyfile`.
The worker entrypoint runs with
`match *`. A single `index.php` supports both modes by detecting
`FRANKENPHP_WORKER`. The default host port is `8088` (override with
`WEB_PORT=8080 docker compose up --build`). The project directory is mounted at
`/app` for live edits; run `composer dump-autoload -o` after changing
`composer.json`.

### Manage with Dockge (optional)

Dockge can manage this project directory as a Compose stack directly. For
example, run Dockge locally with the project's parent directory as the stacks
directory, then open the `pluxleaf` stack in the Dockge UI:

```bash
docker run -d --name dockge --restart unless-stopped -p 5001:5001 \
  -v /var/run/docker.sock:/var/run/docker.sock \
  -v /opt/dockge/data:/app/data \
  -v /path/to/projects:/path/to/projects \
  -e DOCKGE_STACKS_DIR=/path/to/projects \
  louislam/dockge:1
```

Click **Restart** in the stack view after changing `docker-compose.yml` or
rebuilding the image; `storage/` and `src/Lang/` persist across restarts.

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
  default, `test` provider only when `app_env` is `test`), fail-closed when
  unconfigured or the verification call fails.
- **i18n**: available languages are autodetected from `src/Lang/*.php` files (the
  shipped files are `src/Lang/fr_FR.php`, `src/Lang/en_US.php` and `src/Lang/ar_MA.php`;
  adding e.g. `src/Lang/de_DE.php` makes German available automatically, and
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
  use the per-engine `schemas/schema.*.sql` and `schemas/init.*.sql` files.
- **Security**: authenticated admin routes, CSRF tokens on admin mutations,
  session ID regeneration, idle and absolute (24 h) expiration,
  `password_hash(PASSWORD_DEFAULT)`, login throttling (5 failures / 15 min lock),
  HTML escaping, full rich-text allow-list on save and render, write-only
  secrets, owner-only (`0600`/`0700`) storage files, upload validation and
  random stored filenames, production-safe errors. `app_env` in `config.json`
  is a closed set (`production`, `test`); unset or unrecognised values behave
  as production.

## Project layout

- `index.php` — front controller / FrankenPHP worker entry
- `src/` — Slim app, controllers, repositories, services, sanitizer, captcha
- `src/Templates/` — public and admin PHP templates
- `public/assets/` — vendored `mu.min.js`, `mu-setup.js`, `oat.min.css/.js`,
  `trix.js/.css`, plus `app.css` (theme/layout), `app.js` (live theme preview,
  dynamic language dropdowns, minimal submenu handling, native-navigation guard),
  `slug-autocomplete.js` (loaded on admin pages, active on new article/page/category forms),
  `trix-custom.js` (Trix toolbar/source/image/alignment customizations loaded only
  on editor pages), `oat-table.min.css` (oat-table extension CSS) and
  `oat-table-admin.js` (admin select-all/delete-all behavior)
- `schemas/` — SQL schema/seed scripts per engine (`schema.*.sql` / `init.*.sql` for SQLite, MariaDB and PostgreSQL; timestamps are BIGINT Unix seconds everywhere)
- `src/Lang/` — editable language files
- `config.json` — runtime configuration (environment, base URL, paths, database connection; mode `0600`)
- `storage/` — runtime database/uploads/downloads and secrets (git-ignored, owner-only)
- `docker-compose.yml` (with inline Dockerfile build), `Caddyfile` — FrankenPHP deployment

### HMVC modules

Bundled modules live in top-level `modules/` (one `module.json` per module:
`id`, `name_key`, `description_key`, `locked`, `order`, optional `dashboard`
card and generic `provides` capabilities). Locked core modules (`core`,
`categories`, `articles`, `pages`, `extensions`) cannot be disabled.
Extensions (`downloads`, `translations`, `captcha-gd`, `captcha-hcaptcha`)
can be enabled/disabled in **Admin → Extensions**; state is stored as JSON in
the DB `settings` key `module_params` (`{"<id>":{"enabled":bool}}`).
Each module may contain `Lang/` (lazy-loaded only for enabled modules),
`Templates/`, `css/`, `js/` and its PHP classes (PSR-4 `Pluxleaf\Modules\`).
The CAPTCHA interface stays in `src/Captcha/`; provider implementations are
auto-discovered from `modules/*/Verifiers/`. Dashboard navigation cards are
generated from module manifests.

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
