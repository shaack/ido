# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

**ido** is a personal project management, todo, time tracking and billing tool for the self-employed
(see `web/README.md`). It is a **CakePHP 5.3** application running on **PHP 8.4**.
All application code lives under `web/`; `compose/` holds the local Podman/Docker dev stack.

Single user, single tenant, behind HTTP basic auth on the server. There is no application-level
authentication.

## Running the dev environment

From the repo root:

```bash
./run.sh              # starts podman machine if needed, then `podman compose up --build` in compose/
```

This brings up two containers (`compose/docker-compose.yml`):
- **web** — `php:8.4-apache` (see `compose/php.Dockerfile`), mounts `../web` to `/var/www/html`.
  Reachable at http://localhost:21001 and https://localhost:22001 (host ports from `compose/.env`, see `~/Shared/Work/PORTS.md`).
- **db** — `mysql:8.0`, database `main`, root password `d3v_p455`, host port 23001. Data persists in
  `compose/volumes/data/`, which is **gitignored** — the dev DB is local only and is not backed up
  by the repo.

The app's DB connection for the container is preconfigured in `web/config/app_local.php`
(host `db`, database `main`). This file is normally gitignored in CakePHP but is present here.

Do not run PHP from the host: the local CLI is far newer than the container and the two disagree.
Use `podman exec -w /var/www/html ido-web php ...`.

## Common commands

```bash
cd web
composer test          # PHPUnit — but see below, the suite tests nothing
bin/cake <command>     # CakePHP console
```

`bake` and the CodeSniffer were removed as unused. `composer cs-check` no longer exists.

### The test suite does not actually test anything

Do not trust a green run. The classes under `tests/TestCase/` are unmodified `bake` stubs, nearly
every method is a `markTestIncomplete()`. There is also no test schema: `tests/schema.sql` is the
untouched skeleton placeholder with zero `CREATE TABLE`, and `tests/bootstrap.php` builds the schema
via `(new Migrator())->run()` from `config/Migrations/`, which is empty.

**Verify changes against the running app, not against the test suite.** Drive the actual route with
curl, compare numbers against the database, and check `web/logs/error.log`.

### E2E tests (Puppeteer)

`e2e/` holds real browser tests against the running local stack (`./run.sh` first), not deployed.
They cover the stopwatch (`/time-trackings/track/<id>`, its localStorage persistence, the save with
quarter-hour rounding) and the running-timer markers in task list and dashboard. Every test fails
on any JavaScript error on the page.

```bash
cd e2e && npm install && npm test          # IDO_URL=… to target another host, HEADLESS=false to watch
```

They create one empty time tracking per suite via `/timeTrackings/add` (the app deletes empty ones
after three days) and intercept the save POST, so nothing is written to the database. Run them after
touching `templates/TimeTrackings/track.php` or `webroot/assets/scripts/running-timers.js`. Watch out
for `?>` at the end of a line inside inline JavaScript: PHP swallows the newline after it, which once
glued two statements together and killed the stopwatch silently.

## Domain model & architecture

```
Customer ──hasMany──> Contacts
    └────hasMany──> Project ──belongsTo──> ProjectStatus (lookup)
                       └──hasMany──> Service ──hasMany──> Task ──hasMany──> TimeTracking
```

A **TimeTracking** (duration in hours) hangs off a Task. Billing walks the whole chain back up to the
Customer, so controllers `contain` the full path, e.g.
`['Tasks', 'Tasks.Services', 'Tasks.Services.Projects', 'Tasks.Services.Projects.Customers']`.
Routing is default `DashedRoute` fallbacks, no custom routes.

### Billing rules — read before touching any of this

- **`Service::effort()`** is what gets billed and equals **`Service::effortTracked()`**, the raw sum
  of tracked time. Nothing is rounded on the invoice (since 2026-12-02; before, it was rounded to
  quarter hours per service). `Service::costs()` multiplies it by the hourly rate. The only quarter-hour
  rounding left is in the stopwatch: "Add stopwatch time and save" rounds the entry **up** to the next
  quarter hour before saving (`templates/TimeTrackings/track.php`).
- **`Service::fixed_price`** (a euro amount, nullable) overrides the time calculation. If it is set,
  `costs()` returns it and ignores the tracked time entirely. Tasks and time tracking on such a
  service therefore do **not** raise the invoice, they only make the real effort and the margin
  visible. Negative amounts are used as deduction lines for installments already paid.
- The **Stundennachweis** (`TimeTrackingsController::export($projectId)`) is the document that backs
  the invoice. It lists the individual trackings and their sum. Since nothing is rounded, that sum
  times the hourly rate matches the time-based part of the invoice, so there is no separate
  reconciliation table any more.
- **`Service::effort_est`** is the estimate in hours and feeds the **offer** only
  (`Project::effortPlanned()` / `costsPlanned()`). It never touches the invoice.

### Project-specific pieces to know

- **`EffortHelper`** (`src/View/Helper/EffortHelper.php`) — `hours()` renders hours with two
  decimals in the current locale, unrounded. There used to be an `effort()` that rounded to quarter
  hours for display; it is gone, because displayed hours must equal the billed ones.
- **`MarkdownHelper`** (`src/View/Helper/MarkdownHelper.php`) — the only place Markdown gets
  rendered. Loaded in `AppView`, runs Parsedown in **safe mode**, so raw HTML in notes is escaped.
  Never instantiate `Parsedown` in a template. `toHtmlWithHashtags()` escapes the `#` *before*
  parsing (otherwise a hashtag opening a line would become a heading) and wraps it in a `<span>`
  *after* parsing.
- **`PreserveNullBehavior`** (`src/Model/Behavior/PreserveNullBehavior.php`) — on `beforeMarshal` it
  converts empty-string form values to `null` for nullable columns, so blank fields do not overwrite
  nullable columns with `''`.
- **`AjaxView`** (`src/View/AjaxView.php`) — switches to the `ajax` layout for AJAX responses.
- Locale is **de_DE** and the timezone **Europe/Berlin**, both as committed defaults in
  `config/app.php`. They used to depend on `config/.env`, which is gitignored — when that file went
  missing the app silently fell back to `en_US` and rendered `3.5` and `$` on invoices.

### CakePHP 5 traps this codebase already walked into

- **`contain` in paginator settings is silently ignored.** `$this->paginate = ['contain' => [...]]`
  no longer works. Build a query with `->contain()` and pass that to `paginate()`. When it broke, the
  associations came back `null` and it looked like corrupt data.
- **Sorting by an associated field needs `sortableFields`.** Without it CakePHP silently drops the
  sort, and the column header becomes a link that does nothing. Ten such links existed. Fields that
  are computed in PHP (`effort()`, `costs()`) cannot be sorted at all, they are not columns.
- **`Entity::has()` returns true for a field set to `null`.** Use `hasValue()` for the old behaviour.
- **`SelectQuery` is not a collection.** `$query->sumOf()` is gone, use `$query->all()->sumOf()`.
- The global `h()`, `env()`, `__()` moved into namespaces. `composer.json` autoloads CakePHP's
  `functions_global.php` files to keep the 574 existing call sites working.

## Design and layout

The app shell lives in `templates/layout/default.php`: a sidebar with grouped navigation, the content
on a "sheet", and below `lg` a bottom tab bar with the sidebar as an offcanvas. `/` is the dashboard
(`DashboardController`). `AppController::beforeRender()` sets the two numbers of the navigation:
open tasks (same rule as the task list, open tasks in projects with status 15) and hours tracked
today.

Styles are SCSS on Bootstrap 5.3 in `webroot/assets/styles/`, compiled by hand and committed:
`cd web/webroot/assets/styles && sass --quiet screen.scss screen.css`. The layout links it with
its mtime as version, so a deploy is never hidden by the cache. Do not recompile `print.css`
without checking invoices and offers.

- The logo is the wordmark "I.do" modelled on shaack.com: Inter Bold (only weight 700 is
  self-hosted), text colour, pure white in dark mode, the dot in shaack.com orange `#d14900`
  (`element/logo.php`). The orange is brand only, not part of the palette. The favicon
  (`webroot/favicon.svg`) is still the stopwatch from the former logo. The palette comes from the former three-colour logo and carries meaning: green for running work and tracked time, amber
  for marked or waiting, blue for actions and links. They are CSS variables `--ido-*` in
  `_theme.scss`, defined for light and dark (`data-bs-theme`, set by bootstrap-auto-dark-mode).
  Use the variables in templates, not Bootstrap colour classes.
- Type: Bricolage Grotesque for titles and large figures, Public Sans with tabular figures
  for everything else, self-hosted in `webroot/assets/fonts/`.
- Most templates are baked CakePHP markup. `_main.scss` styles that markup globally (`h3` as page
  title, `aside.column .actions` as toolbar, bare tables and forms). New or reworked pages use
  `.page-head`, `.page-title` and `.page-actions` instead.
- Elements: `icon` (inline SVG stroke icons, the Font Awesome subset has only six glyphs) and
  `ruler`, the quarter-hour ruler for tracked hours.

## MCP endpoint

`/mcp` serves the Model Context Protocol for agents like Claude Code (`src/Mcp/`, modelled on the
MCP AddOn of Reboot CMS). `McpMiddleware` sits before routing and CSRF and answers stateless
JSON-RPC over POST. `Tools` reads customers, projects, tasks and time trackings and creates services,
tasks and time trackings. Nothing can be deleted. Effort and amounts come from the entity methods,
so they match the invoice.

Auth is a token in the header `X-Ido-Token`, checked against `Mcp.tokenHash` (SHA-256) in
`config/app_local.php`. Without that key the endpoint answers 404. Locally the token is
`ido-dev-token`. On the server the Plesk basic auth stays in front, so the client sends
`Authorization: Basic …` plus `X-Ido-Token`. `app_local.php` is excluded from the deploy, the server
hash is maintained there by hand.

## Database backups

`App\Backup\DatabaseBackup` writes gzipped SQL dumps to `web/db-backups/` (gitignored, excluded
from the deploy, locked with a `.htaccess`). The directory must not be called `backups/`, that
collides with the route `/backups` and Apache answers 403. The dump is built in PHP, not with
mysqldump, because the SSH console on Plesk only has PHP 7.2. It reads all tables in one consistent
snapshot, one statement per line, and works with `gunzip -c … | mysql` as well. Floats are written
with `var_export()`: PDO returns doubles as PHP floats, and `(string)` cuts them to 14 digits.

Backups happen automatically, there is no cron: once a day on the first request (`AppController`)
and before every MCP write tool, at most once an hour. If that backup fails, the write is refused.
By hand via the page `/backups` (create, download), `bin/cake backup` and the MCP tools
`list_backups` and `create_backup`. Retention: everything from the last 7 days, then the newest per
day up to 90 days, then the newest per month.

Restoring is console only, never web or MCP. Locally `bin/cake backup --restore <name>`, which backs
up the current state first. On the server the SSH console has no PHP 8.4, so there it is
`gunzip -c db-backups/<name> | mysql -u <user> -p <database>` with the credentials from the server's
`config/app_local.php`, after taking a fresh backup on `/backups`.
`./pull-backups.sh` copies the server's backups to `~/Shared/Work/Projects/Ido/backups/` over SSH.

## Dead columns kept for their data

These are gone from the code but still in the database, so historic values survive. Do not
reintroduce them, and do not be surprised to find them in `SHOW COLUMNS`:

`projects.parent_id`, `projects.notes`, `projects.fixed_price`, `projects.invoice_type`,
`projects.end_est`, `services.effort`, `services.costs`, `services.notes`.

`services.effort` and `services.costs` are the pre-time-tracking way of recording effort, last used
in 2022. They disagree with the computed values for 478 of 618 services.

Careful when reading SQL: there is a `services.fixed_price` (double, an amount, live) **and** a
`projects.fixed_price` (tinyint, a dead flag). Same name, different tables, different meaning.

## Deployment

`./deploy.sh` mirrors `web/` to the Plesk host via SFTP (`lftp mirror --reverse --delete`), excluding
`config/app_local.php`, `config/.env`, `logs/`, `tmp/`. `--dry-run` shows what would happen,
deletions included.

The upload includes the **locally built `web/vendor/`**, there is no `composer install` on the
server. Three consequences:

- The script rebuilds `vendor/` with `composer install --no-dev` before uploading and restores the
  dev state afterwards via an `EXIT` trap.
- It then **boots the production build** in the container before uploading anything, with a
  temporary `config/.env` in place, because the server has one. This catches packages that are needed
  at runtime but sit in `require-dev`. That exact mistake once took the site down
  (`josegonzalez/dotenv`).
- Composer must resolve against the *server's* PHP version, not the local CLI's, which is what the
  `config.platform.php` pin in `web/composer.json` is for. Keep it in sync with Plesk and
  `compose/php.Dockerfile`.

`tmp/` is excluded, so the server keeps its old schema and routing cache across deploys. After a
schema change or a framework update, clear `tmp/cache/models/` and `tmp/cache/persistent/` in Plesk.

## Schema changes

There is **no migrations workflow** — `config/Migrations/` is empty and the schema evolves via raw
SQL. Record every change in `web/docs/schema_changes.md`, including the order it has to run in
relative to the deploy. `web/docs/add_field.md` and `web/docs/migration.md` hold older notes.

## Writing style (German prose)

User-facing German text follows the global rules in `~/.claude/CLAUDE.md`: avoid em/en dashes as a
stylistic device, use colons sparingly, write number ranges with a plain hyphen. Code is exempt.
Do not add `Co-Authored-By:` trailers to commits.
