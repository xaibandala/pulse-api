# PulseAPI setup guide

This guide covers local installation, daily startup, optional MySQL/Redis configuration, and the supplied Docker deployment. Run commands from the repository root unless a step says otherwise. Examples use PowerShell.

If the application already runs on this computer, skip installation and use [Daily startup](#daily-startup). For the application workflow, see [USER_GUIDE.md](USER_GUIDE.md).

## What is used today?

| Component | Current local setup | Docker configuration |
|---|---|---|
| Database | XAMPP MariaDB 10.4.32, `mysql` driver, `pulseapi` database | MySQL 8.4 |
| Queue/cache | Laravel database drivers | Redis 7 |
| Backend | Local PHP / Laravel 12 | PHP-FPM container |
| Frontend | React + TypeScript + Vite | Built files served by Nginx |
| UI | MUI components, custom CSS, Recharts | Same frontend |

The initial local app was tested with SQLite. This checkout was subsequently switched to XAMPP MariaDB using Laravel's `mysql` driver; migrations, API writes and a real queued check were verified. See [MYSQL_RUNTIME.md](MYSQL_RUNTIME.md) for the active configuration and rollback information. Fresh installations using `backend/.env.example` still default to SQLite, as described below. Docker/MySQL 8.4/Redis runtime integration has not been verified on this machine because the Docker daemon was unavailable. See [verification.md](verification.md) for the recorded results.

## Prerequisites

- PHP 8.2 or later, available through `php` in the terminal.
- Composer.
- Node.js 24 or later and npm. The Vite commands use Node's native TypeScript config loading.
- PHP extensions: PDO, `pdo_sqlite` for SQLite, `pdo_mysql` for MySQL, cURL, OpenSSL, mbstring, DOM/XML, fileinfo and tokenizer. The Docker image also enables the extensions needed by the worker.
- Google Chrome for the supplied browser tests.
- Optional: MySQL and Redis for a local service-based setup, or a running Docker Desktop daemon for Compose.

Check the installed tools:

```powershell
php --version
php -m
composer --version
node --version
npm.cmd --version
```

On Windows, `npm.cmd` avoids PowerShell script execution-policy issues with `npm.ps1`.

## First installation: SQLite

### 1. Install and configure the backend

From the repository root:

```powershell
Set-Location backend
composer install

if (-not (Test-Path -LiteralPath .env)) {
    Copy-Item -LiteralPath .env.example -Destination .env
    php artisan key:generate
}

if (-not (Test-Path -LiteralPath database/database.sqlite)) {
    New-Item -ItemType File -Path database/database.sqlite | Out-Null
}
```

Edit `backend/.env` and use these local settings:

```dotenv
APP_NAME=PulseAPI
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
FRONTEND_URL=http://localhost:5173

DB_CONNECTION=sqlite
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

MAIL_MAILER=log
MONITOR_ALLOWED_HOSTS=*
```

Leave `DB_DATABASE` unset for SQLite so Laravel uses `backend/database/database.sqlite`. If switching from a MySQL configuration, remove its `DB_DATABASE` value; a MySQL database name is not a SQLite file path.

Preserve an existing `APP_KEY`. Endpoint headers, request bodies and notification destinations are encrypted using this key. Generate a key only for a fresh installation or an environment that has no key; replacing a valid key can make existing encrypted configuration unreadable.

Still inside `backend`:

```powershell
php artisan config:clear
php artisan migrate
```

### 2. Optionally load the demo

```powershell
php artisan db:seed --class=DemoSeeder
```

Demo credentials:

```text
Email:    demo@pulseapi.dev
Password: PulseDemo2026!
```

The demo creates three sample projects, six paused endpoints, seeded check history and a sample incident. It is demonstration data, not evidence of live monitoring. Existing demo projects are not overwritten. Both the default seeder and explicit demo seeder use the same guarded demo flow; it refuses production environments.

For an empty workspace, skip the seeder and register through the application.

### 3. Install the frontend

From the repository root:

```powershell
Set-Location frontend
npm.cmd ci
```

## Daily startup

Keep the following terminals running. Start each terminal in the repository root.

| Terminal | Working directory | Command | Purpose |
|---|---|---|---|
| 1 | `backend` | `php artisan serve --host=127.0.0.1 --port=8000` | REST API |
| 2 | `backend` | `php artisan queue:work --sleep=2 --tries=3 --timeout=50` | Execute checks and deliver alerts |
| 3 | `backend` | `php artisan schedule:work` | Dispatch due checks every minute |
| 4 | `frontend` | `npm.cmd run dev` | Frontend development server |

Open **http://localhost:5173**. The API health URL is **http://localhost:8000/up**.

Stopping a terminal with Ctrl+C stops that process. Stopping the worker leaves jobs unprocessed; stopping the scheduler prevents new automatic checks from being dispatched. Reopening the dashboard alone does not start these processes.

### Preview the production frontend

Inside `frontend`:

```powershell
npm.cmd run build
npm.cmd run preview -- --port 5174
```

Open **http://localhost:5174**. Keep the backend, worker and scheduler running. Set `FRONTEND_URL=http://localhost:5174` in `backend/.env` when using this address so password-reset links point to the correct frontend, then run `php artisan config:clear` inside `backend` and restart long-running workers.

The existing local preview was started on port 5174. A preview server serves the last build; rebuild after source changes. This server is for local previews, not public production hosting.

## Optional local MySQL configuration

This is a separate database configuration. Changing the driver does **not** copy existing SQLite users, projects or history to MySQL. Keep the SQLite file and application key if you need that data later.

Create an empty database and dedicated account through your MySQL administration tool. For example, an administrator can run:

```sql
CREATE DATABASE pulseapi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pulseapi'@'127.0.0.1' IDENTIFIED BY 'replace-with-your-own-strong-password';
GRANT ALL PRIVILEGES ON pulseapi.* TO 'pulseapi'@'127.0.0.1';
```

Set `backend/.env` to match the actual server and account:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pulseapi
DB_USERNAME=pulseapi
DB_PASSWORD=your-own-password
```

Inside `backend`:

```powershell
php artisan config:clear
php artisan migrate
```

Restart the API, worker and scheduler after changing the connection. Seed only if you want a new demo database in a non-production environment. Avoid `migrate:fresh` on a database whose data you want to retain; it drops tables.

## Optional local Redis configuration

With a reachable Redis service, set the following in `backend/.env`:

```dotenv
REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis
```

Predis is already a Composer dependency; this configuration does not require the PHP Redis extension. Configure a password if your Redis service uses one. Clear Laravel's config and restart all backend processes after changing queue drivers. Jobs already stored in the database queue are not automatically transferred to Redis.

## Email and password-reset delivery

`MAIL_MAILER=log` writes local mail to `backend/storage/logs/laravel.log`; it does not send an email. A password-reset link can be read there during development. Treat this log as private because it can contain reset links.

For actual delivery, configure your SMTP provider in the applicable environment file:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-smtp-username
MAIL_PASSWORD=your-smtp-password
MAIL_FROM_ADDRESS=alerts@your-domain.example
MAIL_FROM_NAME=PulseAPI
```

Use the provider's required port, transport scheme and verified sender. `FRONTEND_URL` must match the address users open. Clear configuration and restart workers after changes. Password-reset emails use the mail configuration; queued alert delivery additionally requires the queue worker.

## Public target restrictions

Monitoring and webhook delivery accept public HTTP(S) targets on ports 80/443 only; webhooks additionally require HTTPS. Localhost, private/reserved networks, embedded URL credentials, unsafe schemes and redirects are blocked. The application validates DNS and pins a validated public address during the request.

`MONITOR_ALLOWED_HOSTS=*` permits any otherwise-valid public hostname. An explicit comma-separated list restricts outbound targets:

```dotenv
MONITOR_ALLOWED_HOSTS=api.your-domain.example,hooks.your-domain.example
```

Include both monitored API hosts and webhook hosts where applicable. Administrators can impose a further allowlist in Settings. Both restrictions apply; the UI cannot broaden the environment allowlist or permit private networks. These target restrictions do not block the application's own database/Redis connections.

## Docker setup

Docker runtime has not been verified locally. The files are supplied for deployment and still need a running daemon, configured secrets and environment-specific verification.

### 1. Prepare the root environment

From the repository root:

```powershell
if (-not (Test-Path -LiteralPath .env)) {
    Copy-Item -LiteralPath .env.example -Destination .env
}
```

The root `.env` is used by Compose. `backend/.env` is used by the local PHP setup. They are separate files.

Set a persistent `APP_KEY`, strong `DB_PASSWORD` and `MYSQL_ROOT_PASSWORD`, application URLs, allowed hosts and real SMTP values in the root file. For a fresh Docker database, a fresh key can be generated with `php artisan key:generate --show` inside `backend` and copied into the root `.env`. This prints a secret; do not commit or share it. When carrying encrypted data into a deployment, preserve the key that encrypted it instead.

Keep `APP_ENV=production` and `APP_DEBUG=false` for a real deployment. Do not load demo accounts in production.

### 2. Build, migrate and start

From the repository root, after starting Docker Desktop:

```powershell
docker compose build
docker compose up -d mysql redis
docker compose run --rm api php artisan migrate --force
docker compose run --rm api php artisan pulse:admin you@example.com
docker compose up -d
docker compose ps
```

The administrator command prompts for a password without displaying it. Open **http://localhost:8080** for the supplied loopback-only deployment. It has no default production administrator password.

Compose supplies Nginx/frontend, API, worker, scheduler, MySQL and Redis services. MySQL/Redis are not published to the host. Their data is kept in named volumes. `docker compose down` stops the services; adding `--volumes` would delete their stored data.

For public hosting, configure HTTPS through your hosting/reverse-proxy infrastructure, use the actual HTTPS URLs, back up MySQL and `APP_KEY`, supervise background work, configure an egress firewall and establish retention rules. No remote hosting deployment is automatically performed by this repository.

## Verification commands

Inside `backend`:

```powershell
php artisan test
php artisan route:list --path=api
php artisan pulse:openapi
```

Inside `frontend`:

```powershell
npm.cmd run build
npx.cmd playwright test --reporter=list
```

Run browser tests only against a development database: they create test accounts and resources. They use an installed Google Chrome and start or reuse API port 8000 and preview port 5174. The recorded local result is 18 PHP tests / 114 assertions and two passing browser tests.

## Troubleshooting

| Symptom | Check |
|---|---|
| Frontend cannot reach the API | Start Laravel on port 8000; the Vite proxy points there. |
| Frontend source changes are missing | Development: use `npm.cmd run dev`. Preview: rebuild, then refresh. |
| `could not find driver` | Enable `pdo_sqlite` or `pdo_mysql` in the PHP installation used by the terminal. |
| SQLite database not found | Create the file; remove an incorrect `DB_DATABASE`; clear config. |
| MySQL connection refused/access denied | Check the running server, host/port, account host and credentials. |
| Endpoint has no new checks | Confirm Active, worker, scheduler, interval and allowed public target. |
| Manual check stays queued | Confirm the worker uses the same environment/database or Redis connection as the API. |
| Connection/TLS check failures | Inspect the target, timeout and the PHP/cURL CA certificate configuration; keep TLS verification enabled. |
| Email marked sent but nothing arrives locally | With `MAIL_MAILER=log`, delivery goes to the Laravel log, not an inbox. |
| Password-reset link opens the wrong address | Correct `FRONTEND_URL`, clear config and request a new link. |
| Redis extension error | Use `REDIS_CLIENT=predis` for the supplied Composer client. |
| Encryption/decryption errors | Restore the correct application key; do not generate another key over existing data. |
| Port already in use | Reuse the intended existing process or stop it before starting another instance. |
| Docker cannot connect to its daemon | Start Docker Desktop; having the CLI installed is not enough. |

Useful backend commands are `php artisan migrate:status`, `php artisan queue:failed` and `php artisan config:clear`. In Docker, inspect `docker compose logs api worker scheduler web`. Review errors before retrying failed jobs with `php artisan queue:retry <job-id>`.
