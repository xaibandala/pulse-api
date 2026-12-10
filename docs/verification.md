# Verification — 10 December 2026

## Passed locally

| Check | Result |
|---|---|
| PHP unit and feature suite | **18 passed, 114 assertions** (`php artisan test`) |
| Browser integration suite | **2 passed** (`npx playwright test --reporter=list`, Chrome) |
| TypeScript + Vite production build | Passed; chart/UI chunks split, no large-chunk warning |
| Database migrations | Applied successfully to local SQLite |
| Demo seeding | Successful; six paused sample endpoints with explicitly seeded history |
| OpenAPI generation | Exported 31 versioned API paths to `docs/openapi.json` |
| Real outbound HTTP transport | Public HTTPS target returned HTTP 200, 2,720 ms, 577 bytes; body discarded |
| Visual review | Desktop, dark and mobile screenshots inspected; corrected inherited dark colors and short-viewport sidebar scrolling |

The feature suite verifies registration, login/logout, reset-password token handling, session revocation, ownership isolation, project/endpoint CRUD, policies, scoped/hashed/expired/revoked keys, network restrictions, due-check reservation, incident creation/deduplication/recovery, manual timelines, email delivery state, webhook failures, repeated-failure alert deduplication, admin configuration, filtered logs and analytics. The pure unit test covers global IPv4/IPv6 and reserved/private address classifications.

The browser suite runs the production bundle against the real local backend. It registers an account, creates a project and endpoint, verifies private URL rejection, creates/revokes a one-time key, edits a profile, deletes the project, signs out, checks the seeded dashboard, switches themes, asserts actual dark text/background colors, captures layouts and verifies mobile navigation without horizontal page overflow. Core requests are not mocked. Screenshots wait for the chart and endpoint data to finish loading.

## Reproduce

```powershell
cd backend
php artisan test
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan pulse:openapi
cd ../frontend
npm ci
npm run build
npx playwright test --reporter=list
```

Browser tests use an installed Google Chrome. For a CI environment, install a compatible browser or adjust the Playwright channel. Tests start or reuse the API on port 8000 and production preview on 5174. Test users and demo data are for the local development database only; do not point browser tests at a production database. The successful resource-flow test deletes its project and revokes its key.

## Screenshots

- [Desktop dashboard](dashboard-desktop.png)
- [Dark dashboard](dashboard-dark.png)
- [Mobile dashboard](dashboard-mobile.png)

## Environment-dependent checks

Docker Desktop's daemon was unavailable, so container image builds, Compose runtime and Docker MySQL 8.4/Redis integration were **not executed locally**. CI is configured to verify MySQL migrations, PHP tests and the frontend build, but no remote workflow run or deployment is claimed. Local queue/cache use the Laravel database drivers; Compose selects Redis and MySQL. The later standalone XAMPP MariaDB verification is recorded below.

Live SMTP delivery, receipt by an external webhook, backups, TLS termination and production egress-firewall rules require operator configuration. The corresponding delivery logic is covered by automated tests; the real outbound transport was checked separately. Browser coverage is Chrome; manual screen-reader and cross-browser audits have not been performed.

## Subsequent XAMPP recovery and database switch

The user ran the prepared backup-first Aria repair script against `C:\xampp82` and started the service. A verified backup of all 820 original data files was retained. Subsequent SQL connectivity and the startup log confirmed MariaDB 10.4.32 was ready on port 3306. This restored startup; it is not a full integrity audit of the installation's legacy databases.

PulseAPI was then switched to a new `pulseapi` database through Laravel's `mysql` driver with a dedicated database account. All seven application migrations ran successfully and demo seeding completed. The original application key, SQLite file and prior connection configuration were preserved.

| Check on the new database | Result |
|---|---|
| Real API project create/delete | Passed; HTTP writes verified directly in `pulseapi` |
| Actual queued public HTTPS monitoring | HTTP 200, 1,585 ms; result persisted in the new database |
| Dashboard analytics | Included the persisted check |
| SQLite application data preservation | Prior record counts unchanged |
| Playwright resource/auth/key/profile flow | Passed against the new connection |
| Playwright desktop/dark/mobile dashboard | Passed against the new connection |
| Runtime processes | API, database worker, scheduler and built frontend preview restarted |

Temporary monitoring fixtures and the verification login were removed. Browser tests also create a development test account; they clean up their temporary project/key. Existing SQLite accounts/history were not imported into the new database. See [MYSQL_RUNTIME.md](MYSQL_RUNTIME.md) for connection details and rollback instructions.
