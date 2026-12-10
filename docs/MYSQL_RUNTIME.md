# Current local MySQL-compatible runtime

Updated on 10 December 2026 after restoring XAMPP database startup.

## Active connection

| Setting | Current value |
|---|---|
| Laravel connection driver | `mysql` |
| Database server | XAMPP MariaDB 10.4.32 |
| Host / port | `127.0.0.1:3306` |
| Application database | `pulseapi` |
| Application credentials | Dedicated database account stored in `backend/.env` |
| Queue / cache / sessions | Laravel database drivers using this database |
| Frontend preview | http://localhost:5174 |
| Backend | http://localhost:8000 |

XAMPP labels the service MySQL, but this installation runs MariaDB. This verification does not claim that the separate Docker MySQL 8.4 configuration was executed.

The application account has privileges on `pulseapi` only. PulseAPI does not run using the XAMPP root account. Its password is not printed in this document; inspect your private `backend/.env` when configuring a local database client.

## What was verified

- SQL connection and server version.
- All application migrations and demo seeding on the new database.
- Real HTTP login and project/endpoint creation through the Laravel API.
- API-created records present in the MySQL-compatible database.
- An actual queued public HTTPS monitoring check completed with HTTP 200 and 1,585 ms response time.
- Dashboard analytics included the persisted monitoring result.
- Temporary verification project/endpoint/results and the temporary login session were cleaned up.
- Record counts for the original SQLite users, projects, endpoints, monitoring results, incidents, keys and notification data were unchanged.

The API, database queue worker, scheduler and frontend preview were restarted for the new connection. The existing demo credentials remain `demo@pulseapi.dev` / `PulseDemo2026!`; its six sample endpoints are paused.

## Original data and rollback

This is a fresh application database. Existing SQLite accounts and history were not copied into MariaDB. They remain in `backend/database/database.sqlite`.

The original `.env`, application key and SQLite record-count snapshot were saved in a private `.cache/mysql-switch-*` directory. The exact backup path is recorded in `.cache/mysql-switch-current.json`. Keep this directory private; the environment backup contains secrets. `.cache` is ignored by Git.

To return to SQLite, stop the app's worker and scheduler, restore the `.env.sqlite.before` file identified by that JSON record to `backend/.env`, run `php artisan config:clear` inside `backend`, and restart the API, worker and scheduler. This changes the connection only; it does not delete the MariaDB database. Do not run `migrate:fresh` or remove database files to switch drivers.

## XAMPP recovery backup

The user ran the backup-first [Aria repair script](../scripts/Repair-XamppAria.ps1) outside the restricted agent session. The original XAMPP data backup is retained at:

```text
C:\xampp82\mysql\recovery-backups\aria-20261210-143053-704\data
```

All 820 copied files were verified before repair. Offline Aria table checks completed, numbered Aria logs were quarantined, and the user started the service from XAMPP. A subsequent SQL connection and the startup log confirmed the server was ready for connections.

Keep this backup. The older installation still has logged duplicate system-table names and an InnoDB replication-state warning. Startup recovery and the new PulseAPI database checks are not a full integrity audit of every legacy database. See [XAMPP_RECOVERY.md](XAMPP_RECOVERY.md) for the diagnosis and scope of repair.

## Start it again later

Start MySQL in XAMPP, then use the four application processes in [SETUP.md](SETUP.md#daily-startup). The active `backend/.env` already selects `mysql`; leave its generated credentials and `APP_KEY` intact. For the built preview, use `npm.cmd run preview -- --port 5174` inside `frontend`.
