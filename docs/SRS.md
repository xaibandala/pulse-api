# PulseAPI requirements specification

## Scope and actors
PulseAPI is a multi-tenant REST API monitoring application. Developers own projects, endpoints, checks, incidents, API credentials and notification rules. Administrators can inspect and manage platform resources. Ownership is enforced on the server, including nested relations and analytics.

## Functional requirements
1. Register, log in, revoke sessions, reset passwords and update a profile with Sanctum authentication. Registration always creates a developer.
2. Create, edit and delete projects in development, staging or production. Endpoints belong to exactly one project and owner.
3. Configure HTTP method, public URL, encrypted headers/body, expected status, interval, timeout, failure threshold and slow threshold. Pause/resume and run checks manually.
4. Dispatch due checks through a scheduler to a Redis queue. Record status, latency, size, success, safe error and timestamp. Prevent overlapping checks.
5. Create one open incident after consecutive failures meet the configured threshold. Record timeline updates and resolve on recovery.
6. Calculate uptime from successful checks divided by total completed checks. No checks means unknown, never 100%. Expose daily time series, latency min/mean/max, failure rates and activity.
7. Issue scoped, expiring API keys; return plaintext once, persist SHA-256 hashes and track last use. Revocation takes effect immediately.
8. Provide paginated searchable logs with endpoint, status and date filtering. Do not store response bodies or secrets in results.
9. Send downtime, recovery, repeated failure and slow alerts through email or public HTTPS webhooks. Persist delivery attempts; retry failures and deduplicate events per rule.
10. Provide responsive React pages for dashboard, projects, endpoints, monitoring, incidents, logs, keys, notifications, settings and administration, including light/dark themes, loading, error and empty states.

## Security and operational requirements
Validate input; enforce ownership and key scopes; rate limit authentication and public API calls. Require strong passwords. Never expose encrypted endpoint configuration in list responses. Use HTTPS and production secrets supplied by operators. Monitor public HTTP(S) targets only: reject credentials, unsafe ports, private/reserved IPs and any DNS answer that is not public. Pin validated DNS results during requests; disable redirects. Apply the same policy to webhook deliveries. Queue work must have bounded timeouts and retry limits. Production requires an egress firewall in addition to application SSRF controls.

## Acceptance checks
Authentication and authorization tests; project and endpoint CRUD; key expiration/scopes/revocation; SSRF policy; check success/failure and incident recovery; alert delivery and deduplication; analytics ownership and empty data. Frontend production build and backend suite pass. Docker has API, frontend, MySQL, Redis, worker and scheduler services. CI repeats tests/build. Sample data is explicitly seeded only.

## Delivery order
Architecture and schema; backend/auth; resource APIs; monitor and incidents; notifications and analytics; frontend integration; tests; deployment and documentation. Each module must document files, schema and route changes before implementation.
