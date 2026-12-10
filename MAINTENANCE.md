# Application Admin Panel: Production Maintenance & Deployment

A Super Administrator-only application panel with a restricted, browser-based
area for running approved Laravel maintenance operations on shared hosting
(InfinityFree) where no SSH access exists. Maintenance operations are
protected by a second, deployment-only password, CSRF, rate limiting, a
concurrency lock, and a full audit trail.

It is **not** a web terminal: no arbitrary Artisan, PHP, SQL, shell, file or
class execution exists. Every runnable command comes from a server-side
allowlist in `config/maintenance.php`.

## Panel separation

- Login continues to send every user, including Super Administrators, to the
  School Dashboard at `/dashboard`.
- The School Dashboard shows an **Admin Panel** switch only to Super
  Administrators. `/admin/dashboard` opens the separate application-admin
  navigation with the existing account, database, maintenance, and
  maintenance-history features. **Back to School Dashboard** returns to
  `/dashboard`.
- `/admin/users` reuses the existing account-management controller and policy
  through Super Administrator-protected routes. The school `/users` routes
  remain permission-based for school administrators.
- Maintenance routes remain under `/admin/maintenance/*` and retain their
  enabled/configuration checks, rate limiting, allowlists, and
  re-authentication requirements. The Admin Dashboard and account-management
  page do not depend on maintenance being enabled.
- Standalone role/permission CRUD, application-settings pages, and a technical
  log viewer are not part of the existing implementation and are not added by
  this panel separation.

---

## URLs & HTTP methods

| Method | URL                                   | Name                             | Purpose                             |
| ------ | ------------------------------------- | -------------------------------- | ----------------------------------- |
| GET    | `/admin`                              | `admin.index`                    | Redirect to the Admin Dashboard     |
| GET    | `/admin/dashboard`                    | `admin.dashboard`                | Application Admin Dashboard         |
| GET    | `/admin/users`                        | `admin.users.index`              | Protected account-management view   |
| POST   | `/admin/users`                        | `admin.users.store`               | Create an account                   |
| PUT    | `/admin/users/{user}`                 | `admin.users.update`              | Update account and role             |
| PATCH  | `/admin/users/{user}/toggle-status`   | `admin.users.toggle-status`       | Activate/deactivate an account      |
| POST   | `/admin/users/{user}/reset-password`  | `admin.users.reset-password`      | Reset an account password           |
| GET    | `/admin/maintenance`                  | `maintenance.dashboard`          | Overview dashboard (safe)           |
| GET    | `/admin/maintenance/diagnostics`      | `maintenance.diagnostics`        | Full system diagnostics (safe)      |
| GET    | `/admin/maintenance/reauthenticate`   | `maintenance.reauth`             | Password prompt                     |
| POST   | `/admin/maintenance/reauthenticate`   | `maintenance.reauth.attempt`     | Verify deployment password          |
| GET    | `/admin/maintenance/migrations`       | `maintenance.migrations.index`   | Migration status (read-only)        |
| GET    | `/admin/maintenance/migrations/run`   | —                                | Migration **confirmation page** (safe) |
| POST   | `/admin/maintenance/migrations/run`   | `maintenance.migrations.run`     | Run pending migrations              |
| GET    | `/admin/maintenance/seeders`          | `maintenance.seeders.index`      | Approved seeder list                |
| GET    | `/admin/maintenance/seeders/run?seeder={approved-slug}` | — | Seeder **confirmation page** (safe) |
| POST   | `/admin/maintenance/seeders/run`      | `maintenance.seeders.run`        | Run one approved seeder or group    |
| GET    | `/admin/maintenance/cache`            | `maintenance.cache.index`        | Cache tools                         |
| GET    | `/admin/maintenance/cache/clear?cache={approved-key}` | — | Cache-clear **confirmation page** (safe) |
| POST   | `/admin/maintenance/cache/clear`      | `maintenance.cache.clear`        | Clear one selected cache            |
| GET    | `/admin/maintenance/cache/rebuild?cache={approved-key}` | — | Cache-rebuild **confirmation page** (safe) |
| POST   | `/admin/maintenance/cache/rebuild`    | `maintenance.cache.rebuild`      | Rebuild one selected cache          |
| GET    | `/admin/maintenance/storage`          | `maintenance.storage.index`      | Storage diagnostics                 |
| GET    | `/admin/maintenance/storage/link`     | —                                | Storage-link **confirmation page** (safe) |
| POST   | `/admin/maintenance/storage/link`     | `maintenance.storage.link`       | Create/verify `public/storage`      |
| GET    | `/admin/maintenance/optimization`     | `maintenance.optimization.index` | Optimization tools                  |
| GET    | `/admin/maintenance/optimization/run?command={approved-key}` | — | Optimization **confirmation page** (safe) |
| POST   | `/admin/maintenance/optimization/run` | `maintenance.optimization.run`   | Run one optimization command        |
| GET    | `/admin/maintenance/history`          | `maintenance.history`            | Audit log with filters + pagination |

### Browser address-bar navigation

You can type or paste an operation URL directly into the browser and press
Enter. **Visiting a URL never executes anything.** GET and POST share the same
address, distinguished only by HTTP method:

- `GET /admin/maintenance/migrations/run` → opens a confirmation page showing
  the exact command, its impact and a **Run Now** button. No command runs, no
  lock is taken, no data changes.
- Clicking **Run Now** submits a CSRF-protected POST to the same URL, which is
  the only path that executes the operation (still requiring a valid
  deployment-password grant).
- Unknown slugs, cache keys or command keys in the query string are validated
  against the server-side allowlist and rejected with an error — the
  confirmation page is never rendered for unapproved operations.

Examples:

```
/admin/maintenance/migrations/run
/admin/maintenance/seeders/run?seeder=roles-and-permissions
/admin/maintenance/cache/clear?cache=config
/admin/maintenance/cache/rebuild?cache=view
/admin/maintenance/storage/link
/admin/maintenance/optimization/run?command=optimize
```

Seeder group confirmation uses `?group={group-slug}`.

---

## Production migration management

The Migrations page compares every `database/migrations/*.php` filename with
Laravel's `migrations` table. It shows executed and pending files, each
executed migration's batch, and migration records whose file is missing from
the deployment. Viewing or refreshing the page is read-only; it never runs
migrations.

### Release workflow

1. Create a new migration locally, for example:

   ```sh
   php artisan make:migration add_example_column_to_students_table
   ```

2. Write a forward-only schema change. Do not edit a migration that has
   already run in production; create another migration for corrections.
   Review its `up()` method carefully and test it against a local/test
   database containing representative data.
3. Commit and push the migration and related application changes. The
   existing GitHub Actions workflow builds the React assets and deploys files
   over FTP; it does **not** run migrations or seeders automatically.
4. Back up/export the live database using the hosting control panel before
   changing its schema.
5. Sign in as a Super Administrator, open **Admin Panel → Database
   Management → Migrations**, and
   select **Refresh Status**. Confirm that the new file is listed as Pending
   and that the connection and tracking-table status are valid.
6. Re-authenticate with the deployment password. Select **Run Pending
   Migrations**, review the confirmation, and run it once. The server invokes
   Laravel's `migrate --force`, which runs pending migrations only. Read the
   returned Artisan output and refresh the page to verify the migration is
   Executed with a batch number and that the pending count is zero.
7. Open **Admin Panel → Activity & Monitoring → Maintenance History** to
   review the administrator, result, start/completion times, and sanitized
   command output.

When there are no pending migrations, the page says:
**“Your database is up to date. There are no pending migrations.”**

If the `migrations` table is missing, the page lists migration files as
pending. An initial run is enabled only when the target database contains no
tables. If other tables already exist, the panel blocks the run because
blindly replaying all migration files could collide with or damage a live
schema. Back up the database and reconcile its existing schema/history before
proceeding. A database connection or metadata-query error is shown as an
error, not misreported as a missing table or as a list of pending migrations.

### Migration troubleshooting and production safety

- **Connection error:** verify database availability and connection settings
  through the host's secure control panel. Do not paste credentials into
  tickets, logs, or this panel.
- **Missing tracking table with existing tables:** do not click through or
  create a blank tracking table manually. First determine which migrations
  correspond to the existing schema, take a backup, and have an administrator
  reconcile the migration history safely.
- **Migration failure:** read the sanitized Artisan output and operation
  history, fix the cause in a new migration or deployment, then refresh status.
  Laravel skips migrations it has already recorded. Never use rollback,
  refresh, fresh, wipe, or table-drop commands to recover production data.
- Existing production migration files must remain unchanged after execution.
  Laravel identifies completed work by migration filename; changing an
  executed file does not create a new tracked migration and can make local and
  production schemas diverge.
- Production migrations are forward-only. Never run `migrate:fresh`,
  `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, or manual
  table truncation/deletion against the live school database.

---

## Required production configuration

Add to `.env` on the server (via your host's file manager — the panel never
edits or displays `.env`):

```dotenv
MAINTENANCE_PASSWORD_HASH="$2y$10$..."   # required — panel denied without it
MAINTENANCE_PANEL_ENABLED=true           # set false to emergency-disable
MAINTENANCE_REAUTH_LIFETIME=900          # seconds a re-auth grant lasts
MAINTENANCE_RATE_LIMIT=10                # requests per minute per user
```

### Configuring the deployment password securely

1. Generate a bcrypt hash **locally** (never commit the plain password):

    ```
    php -r "echo password_hash('YOUR-STRONG-PASSWORD', PASSWORD_DEFAULT);"
    ```

2. Paste the resulting hash into `MAINTENANCE_PASSWORD_HASH` in the server's
   `.env`. Only the hash is stored; the plain password never touches the
   server, the codebase, git, or the audit log.

3. Verify the Admin Panel loads at `/admin/dashboard`, then open
   `/admin/maintenance`. If `MAINTENANCE_PASSWORD_HASH` is missing, maintenance
   pages refuse to run (403) instead of operating unsecured.

### Emergency disable

Set `MAINTENANCE_PANEL_ENABLED=false` in the server `.env` and save. Every
maintenance URL immediately returns 403 for everyone, regardless of role or
password. This is the fastest kill switch and requires only a file edit.

---

## Registering a new approved seeder

Seeders can **only** be executed if registered in `config/maintenance.php`:

```php
'seeders' => [
    // existing entries ...

    'my-new-seeder' => [
        'class'       => Database\Seeders\MyNewSeeder::class,
        'description' => 'What this seeder does.',
        'dangerous'   => false,
    ],
],
```

Rules:

- The browser only ever sends the **slug** (`my-new-seeder`); the class is
  resolved server-side. Arbitrary class names from the request are rejected.
- The class must exist and extend `Illuminate\Database\Seeder` — the panel
  validates this and marks invalid entries as un-runnable.
- `DatabaseSeeder` is intentionally not registered. Never register it.
- Write seeders idempotently (`updateOrCreate` / `firstOrCreate`) so they can
  be re-run safely on production.
- For a bundle, add an entry under `seeder_groups` listing member slugs in
  execution order.

After editing the config, commit and deploy via your normal GitHub Actions
FTP workflow.

---

## Post-deployment workflow (GitHub Actions → FTP)

1. **Deploy code** with your GitHub Actions FTP workflow (build assets with
   `npm run build` in CI so `public/build/manifest.json` ships, or run it
   locally and include `public/build` in the upload).
2. **Open the Admin Panel**: `/admin/dashboard` → verify the diagnostics are
   green (build manifest found, DB connected, key configured). Maintenance
   operations remain available at `/admin/maintenance`.
3. **Re-authenticate** with the deployment password (unlock window: 15 min
   by default).
4. **Check and run pending migrations** — _back up the database first_
   (InfinityFree's control panel offers a database backup/export). Verify the
   pending files on the Migrations page, then use its confirmed action. The
   panel runs only `migrate --force`; rollback/refresh/fresh/wipe are
   hard-blocked. Deployment itself does not migrate or seed the database.
5. **Run approved seeders** if the release added new reference data.
6. **Cache**: clear `config`, `route`, `view` caches first, then rebuild the
   ones the release needs. Route caching fails cleanly if any route uses a
   closure — clear again in that case.
7. **Storage link**: run once on a fresh deployment. On InfinityFree symlinks
   are typically blocked; the panel reports that honestly and never
   overwrites a real directory.

---

## InfinityFree limitations (do not assume — verify per feature)

- **Symlinks**: PHP `symlink()` is commonly blocked on free hosting.
  `storage:link` will report failure rather than pretend success. Safe
  alternative (no private files exposed): in the file manager, create the
  folder `public/storage` and upload only the _public_ subfolders of
  `storage/app/public` (e.g. uploaded student documents that must be served).
  Files in `storage/app/private` or other non-public storage must never be
  copied into `public/`.
- **Database**: phpMyAdmin access only; create backups via the control panel
  (or the panel's diagnostics to confirm connectivity) before migrations.
- **PHP execution time / memory**: shared hosting typically limits requests
  to tens of seconds. A large pending migration set may be cut off mid-run —
  the panel reports failure if it cannot complete, and migrations are
  resumable (already-run migrations are skipped), so re-run after a timeout.
- **File permissions / writability**: check the Storage page. If a directory
  is not writable, raise a support ticket rather than chmod 777.
- **Lock manager**: Laravel's atomic `Cache::lock()` is supported by the
  configured file cache store. Maintenance operations share a 600-second
  lease and release only the lock they own.

---

## Security model summary

- Access requires: authenticated session **and** the `Super Administrator`
  Spatie role (existing role — no new roles/permissions created) **and** the
  panel being enabled **and** `MAINTENANCE_PASSWORD_HASH` configured.
- Sensitive POST operations additionally require a fresh password grant
  (session-based, expires after `MAINTENANCE_REAUTH_LIFETIME` seconds).
- Per-user rate limiting (`maintenance.rate_limit`) on every route.
- One mutating operation at a time via an atomic concurrency lock with a 600 s TTL,
  always released in `finally`.
- All Artisan commands are hardcoded allowlist entries; forbidden commands
  (`migrate:fresh`, `migrate:rollback`, `db:wipe`, …) are blocked even if
  config is tampered with.
- Audit logs store actor, action, target, result, start/completion times,
  sanitized output and IP — never passwords, credentials, stack traces or
  environment values. Seeder runs are recorded in the same history.
- Output is sanitized (secrets redacted, absolute paths masked, truncated)
  before reaching the UI or the log.

## Tests

`tests/Feature/MaintenancePanelTest.php` covers: guest/role denial,
disabled panel, missing password config, reauth required/invalid/valid,
password never logged, GET-confirmation pages rendering without executing
(no audit entries created), unknown slug/key rejection on GET and POST,
approved seeder execution + audit, approved-only POST execution,
history access control, and rate limiting. Migration status, safety guards,
execution output, locking, and audit timestamps are covered by
`tests/Feature/MaintenanceMigrationManagementTest.php`.

The audit log table (`maintenance_logs`) and its operation timing columns
ship as normal forward migrations. The panel can bootstrap the audit table
when the first migration run creates it; until then, audit fallback messages
are written to Laravel's application log.
