# PulseAPI documentation

- [Setup guide](SETUP.md): requirements, SQLite setup, daily startup, MySQL/Redis options, email, Docker and troubleshooting.
- [User guide](USER_GUIDE.md): projects, endpoints, monitoring, incidents, logs, keys, alerts, settings and administration.
- [Software requirements](SRS.md): scope and acceptance requirements.
- [Architecture and ERD](architecture.md): components, data relationships and deployment design.
- [OpenAPI specification](openapi.json): versioned REST API contract.
- [Verification record](verification.md): local test results, screenshots and environment-dependent checks.
- [Current MySQL-compatible runtime](MYSQL_RUNTIME.md): active XAMPP connection, verification, preserved SQLite data and rollback.
- [XAMPP startup recovery](XAMPP_RECOVERY.md): Aria error diagnosis and backup-first repair.

The current local checkout uses the `pulseapi` database on XAMPP MariaDB through Laravel's `mysql` driver. Fresh environment templates default to SQLite. The separate Docker configuration selects MySQL 8.4 and Redis; that runtime still needs environment-specific verification.
