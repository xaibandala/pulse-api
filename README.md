# PulseAPI

A Laravel 12 + React/TypeScript API monitoring workspace. Includes project and endpoint management, queued checks, uptime and latency analytics, incidents/timelines, request logs, hashed scoped keys, email/webhook alerts, administrator views and light/dark responsive UI. Core screens query the backend; sample history exists only in the explicit demo seeder.

Detailed documentation: [Setup guide](docs/SETUP.md), [User guide](docs/USER_GUIDE.md), and [Documentation index](docs/README.md).

Current local checkout: [XAMPP MariaDB with Laravel's MySQL driver](docs/MYSQL_RUNTIME.md). The original SQLite data is retained; fresh installations below still default to SQLite.

## Local setup (PHP 8.2+, Composer, Node 24+)

```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoSeeder
php artisan serve --host=127.0.0.1 --port=8000
```

The scaffold's local environment uses SQLite and database queues/cache for an easy start. Create `backend/database/database.sqlite` if it does not exist. For MySQL, set `DB_CONNECTION=mysql`, host/port/database/user/password, create the empty database, and migrate. For Redis, set `REDIS_CLIENT=predis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `REDIS_HOST` and restart workers.

In separate terminals:

```powershell
cd backend
php artisan queue:work --tries=3 --timeout=50
```

```powershell
cd backend
php artisan schedule:work
```

```powershell
cd frontend
npm ci
npm run dev
```

Open http://localhost:5173. Demo account: **demo@pulseapi.dev / PulseDemo2026!**. The demo has seeded history and paused endpoints. Edit/resume an endpoint to collect real checks. New registrations get empty workspaces. The demo seeder refuses production and does not overwrite existing projects. Do not run the scaffold's generic DatabaseSeeder in production.

Dashboard sign-in uses Sanctum's stateful session cookies with CSRF protection, so browser reloads restore the session until it expires or you sign out. The browser does not persist bearer tokens. API credentials are returned once, hashed in the database, scoped `read`/`write` and supplied as `X-API-Key`. Account, administrator and API-key management require a dashboard session. Password changes revoke API tokens and invalidate other dashboard sessions. Token-based login and registration endpoints remain available for programmatic clients.

## Use the platform

Create a project, choose its environment, then add an endpoint. HTTP methods with side effects are sent exactly as configured: use dedicated health endpoints. Headers and bodies are encrypted with the Laravel application key and hidden in responses; leaving them blank during edits preserves them. JSON `{}` clears headers. Polling refreshes the dashboard and logs every 30 seconds. Manual tests enqueue a real check; a queue worker must run to see results. Intervals have a 60-second minimum; the scheduler runs every minute, so arbitrary intervals are checked on the next scheduler tick.

The first failed check changes availability; an incident opens only when the endpoint's consecutive failure threshold is reached. One open incident is maintained while an endpoint keeps failing. Recovery resolves it automatically. Manual updates append an incident timeline entry. Uptime is successful completed checks / all completed checks. No checks means unknown. Daily aggregation uses UTC; timestamps display in the browser timezone. Endpoint list aggregates cover stored history; dashboard periods default to seven days and support up to 90 days.

Create notification rules for email or public HTTPS webhooks. Scope a rule to one endpoint or all your endpoints, select downtime/recovery/slow/repeated_failure, and choose thresholds. Slow alerts are deduplicated per endpoint/hour; downtime/recovery per incident. Failed deliveries retry three times with backoff, appear in delivery history and can be retried manually. Webhooks include an `Idempotency-Key` header; receivers should deduplicate it. SMTP is required for real emails and password resets; local `MAIL_MAILER=log` writes email content to `backend/storage/logs/laravel.log`.

## API contract

See [OpenAPI 3 specification](docs/openapi.json), [SRS](docs/SRS.md) and [architecture/ERD](docs/architecture.md). Import the JSON into Swagger Editor or Postman. Regenerate after route changes:

```powershell
cd backend
php artisan pulse:openapi
php artisan route:list --path=api
```

All routes use `/api/v1`. Success responses are `{ "data": ... }`; paginated lists use `{ "data": { "data": [], "current_page": 1, "last_page": 1, "total": 0, ... } }`. Failures return `message` and `errors`. JSON writes require `Content-Type: application/json`.

| Resource | Routes / behavior |
|---|---|
| Authentication | POST auth/register, auth/login, auth/logout, auth/forgot-password, auth/reset-password; GET auth/me; PUT auth/profile |
| Projects | GET/POST projects; GET/PUT/DELETE projects/{id}; detail includes analytics and endpoints |
| Endpoints | GET/POST endpoints; GET/PUT/DELETE endpoints/{id}; POST endpoints/{id}/test (202) |
| Monitoring | GET monitoring/history, monitoring/uptime, monitoring/response-time |
| Analytics | GET analytics/dashboard, analytics/uptime, analytics/response-time; days=1–90, endpoint_id |
| Incidents | GET incidents and incidents/{id}; PATCH incidents/{id} with status/message |
| Keys | GET/POST api-keys; DELETE api-keys/{id}; plaintext only on creation |
| Logs | GET logs and logs/{id}; endpoint_id, status_code, from, to, search filters |
| Notifications | GET notifications (delivery history), notifications/configurations; POST configurations; PUT/DELETE configurations/{id}; POST notifications/{id}/retry |
| Administration | GET admin/users; PATCH admin/users/{id} (name, role_id); GET/PUT admin/configuration |

Lists support page/per_page (maximum 100). Endpoints support project_id/search; incidents support status. Unknown/foreign resources return 404. Admins see platform-wide projects/endpoints/analytics; keys and notification destinations remain owner-managed. Administrators can edit the platform public-host allowlist and response-size limit in Settings. Environment allowlists remain an additional restriction, and private/reserved IP blocking cannot be disabled.

## Security

Public HTTP(S) targets on ports 80/443 only. Target validation rejects embedded credentials, private/reserved IPv4/IPv6, cloud metadata addresses, unsafe schemes, mixed public/private DNS answers and disallowed hosts. Requests revalidate DNS and pin the selected address with cURL `CURLOPT_RESOLVE`, preserve TLS hostname verification, disable proxy inheritance and redirects, and abort bodies above 2 MB. Redirects are recorded as statuses rather than followed. Set `MONITOR_ALLOWED_HOSTS=api.example.com,status.example.com` to restrict to explicit exact hostnames (`*` means any public host). Apply an outbound network firewall as an additional boundary in real deployments. The same public-target policy applies to webhooks.

Endpoint headers, request bodies and notification destinations are encrypted at rest; results and notification payloads omit headers/bodies and use sanitized errors. Keep `APP_KEY` secret and backed up: changing it without a previous-key rotation plan makes encrypted configuration unreadable. Authentication is rate limited; list data and related resources are scoped by owner. Production requires HTTPS, strong deployment secrets, SMTP, queue supervision, failed-job monitoring, database backups and retention policies.

## Docker

Start Docker Desktop. Copy root `.env.example` to `.env`, set DB_PASSWORD, MYSQL_ROOT_PASSWORD, SMTP and APP_KEY. Generate a fresh key with `cd backend; php artisan key:generate --show`, then set it in root `.env` without committing it.

```powershell
docker compose build
docker compose up -d mysql redis
docker compose run --rm api php artisan migrate --force
docker compose run --rm api php artisan pulse:admin you@example.com
docker compose up -d
```

Open http://localhost:8080. Nginx proxies `/api` to PHP-FPM; worker and scheduler run separately. MySQL/Redis ports are private. The web port binds loopback by default; place a TLS reverse proxy in front for a public deployment. Never publish the built-in PHP development server. Deploy updates by rebuilding images, taking a backup, running migrations once, and recreating application/worker containers. Roll back application images only when migrations remain compatible. `docker compose logs worker scheduler` diagnoses background checks; `php artisan queue:failed` lists exhausted jobs. CI verifies PHP tests, MySQL migrations and the React production bundle, then uploads the bundle; no hosting provider is assumed and CI does not auto-publish.

## Verification

```powershell
cd backend
php artisan test
cd ../frontend
npm run build
```

PHP tests cover authentication, tenant isolation, CRUD, SSRF, incidents/recovery, keys, alerts, scheduler reservation and analytics. Development uses SQLite; CI also checks MySQL migrations. Docker runtime and live SMTP/webhook delivery require running services and operator-provided destinations. Build and test evidence is recorded in `docs/verification.md`.
