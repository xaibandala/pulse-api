# How to use PulseAPI

PulseAPI is a self-hosted, SaaS-style API monitoring workspace. The React dashboard uses MUI components, custom CSS and Recharts, connected to a Laravel REST API.

The visible **PRO** badge is currently a visual placeholder. There are no paid plans, subscriptions, billing or premium feature gates.

For installation and startup commands, see [SETUP.md](SETUP.md).

## 1. Open the application and sign in

| Mode | Address |
|---|---|
| Development frontend | http://localhost:5173 |
| Built frontend preview | http://localhost:5174 |
| Supplied Docker deployment | http://localhost:8080 |

Use the address corresponding to the server you started. The current local preview was started on port 5174.

If the demo seeder was run, sign in with:

```text
Email:    demo@pulseapi.dev
Password: PulseDemo2026!
```

This is a demo administrator account for local development. Its history is seeded and its endpoints start paused. New accounts created with **Create an account** are developers with empty workspaces.

The current local checkout uses a fresh `pulseapi` database on XAMPP MariaDB through Laravel's MySQL driver. Accounts/history from the previous SQLite database were preserved in the SQLite file and were not transferred automatically. See [MYSQL_RUNTIME.md](MYSQL_RUNTIME.md) for details.

Dashboard authentication stays in memory and expires after at most 24 hours. Refreshing or reopening the page requires signing in again. Use **Forgot password?** for a reset link; actual email delivery requires SMTP configuration. With the local log mailer, reset links are written to the Laravel log.

## 2. Create a project

1. Open **Projects**.
2. Select **Create project**.
3. Enter a name and optional description.
4. Choose **production**, **staging** or **development**.
5. Save the project.

Projects organize endpoints by application or environment. Use the view action to inspect a project's endpoints and analytics, or the edit action to change its details.

Deleting a project also deletes its endpoints, check results and incidents. The confirmation explains this before deletion.

## 3. Add an endpoint

Open **API Endpoints**, select **Add endpoint**, and complete the form. A project must exist before an endpoint can be added. The action waits until project choices are available.

| Field | Meaning |
|---|---|
| Endpoint name | A recognizable name, such as `Orders health`. |
| Project | The project that owns this endpoint. |
| Public endpoint URL | The full public HTTP or HTTPS address. |
| HTTP method | GET, POST, PUT, PATCH or DELETE. |
| Request headers | Optional JSON object containing string values. |
| Request body | Optional raw text sent with the request. |
| Expected HTTP status | A status code from 100 to 599; default 200. |
| Check interval | Seconds between due checks; allowed range 60 to 86,400. |
| Timeout | Seconds allowed for the request; allowed range 1 to 30. |
| Failures before incident | Consecutive failures needed to open an incident; 1 to 20. |
| Slow threshold | Successful checks above this response time are flagged slow; milliseconds, 1 to 30,000. |
| Monitoring active | Enables automatic monitoring and manual queued checks. |

For a first monitor, use a public health endpoint you control, GET, expected status 200, interval 300 seconds, timeout 10 seconds and failure threshold 3.

Example headers:

```json
{
  "Accept": "application/json",
  "Authorization": "Bearer your-target-api-token"
}
```

For a JSON body, add `Content-Type: application/json` in the headers and enter the raw JSON as the body. Requests using POST, PUT, PATCH or DELETE can change the target system; configure a dedicated monitoring/health route appropriate for the method you choose.

Only permitted public targets on ports 80/443 are supported. URLs on localhost, private networks and cloud metadata services are rejected. Redirects are recorded as responses and are not followed. An administrator/environment allowlist can restrict targets further.

Headers and bodies are encrypted in the database and hidden in API read responses. When editing, leaving those fields blank preserves the existing values. Enter `{}` to clear saved headers. Keep the Laravel application key unchanged so the stored configuration remains readable.

## 4. Start monitoring and run a manual check

1. Edit the endpoint and enable **Monitoring active**.
2. Save it.
3. Confirm the queue worker and scheduler are running; see [Daily startup](SETUP.md#daily-startup).
4. Use the play/test action on the endpoint to queue a manual check, or wait for the next scheduled check.
5. Open **Request Logs** to inspect the result.

A queued confirmation does not mean the request has completed. The worker performs the request. The manual test action is disabled for paused endpoints.

The scheduler runs once per minute. A due endpoint is dispatched on a scheduler tick, so an arbitrary interval can run later than its exact second value. Dashboard, endpoints and log views refresh periodically; several views poll every 30 seconds.

Each completed check records status code, elapsed milliseconds, response size, time, success and a sanitized error when applicable. Request secrets and response bodies are not stored in monitoring results.

## 5. Read the dashboard and monitoring views

| Value | Interpretation |
|---|---|
| Total endpoints | Endpoints visible to the signed-in user. |
| Online/offline | Active endpoints classified by their latest completed check. |
| Paused | Endpoints with monitoring disabled. |
| Awaiting check | Active endpoints without a completed classification. |
| Overall uptime | Successful completed checks divided by all completed checks in the selected period. |
| Average response time | Mean response time across completed checks in the selected period. |
| Active incidents | Incidents that have not been resolved. |
| Failure rate | Failed completed checks divided by all completed checks in the selected period. |

Use the period selector for the last 24 hours, 7 days, 30 days or 90 days. Response-time charts show daily aggregates; expand **View chart data** for the table alternative. Minimum, average and maximum latency appear below the chart. Recent incidents and activity provide links into the detailed views.

No check history means **No data**, not 100% uptime. Dashboard analytics use the selected period; endpoint list aggregates cover the stored history. Daily aggregation uses UTC. Displayed timestamps use the browser's local timezone.

Historical data remains visible when an endpoint is paused. The paused banner means new automatic checks are stopped; a previously recorded incident is not automatically resolved merely by pausing its endpoint.

## 6. Work with incidents

An endpoint's first failed check changes its latest availability to offline. An incident opens only after its configured consecutive-failure threshold is reached. Continued failures keep the same open incident; successful recovery resolves it automatically.

1. Open **Incidents** and optionally filter by status.
2. Use the view action to see its endpoint, times, duration, error details and timeline.
3. Select **Update incident** for an unresolved incident.
4. Choose a status and enter a timeline message, then save.

Statuses are **investigating**, **identified**, **monitoring** and **resolved**. Resolved incidents cannot be reopened through the update API. Later downtime can create a new incident.

## 7. Inspect request logs

Open **Request Logs** for paginated monitoring results. Filter using endpoint name search, endpoint ID, status code and date range. The endpoint ID is available from the endpoint API response. Clear filters to return to the full visible history.

The result status distinguishes success, slow successful checks and failure. Use the view action for the check's HTTP status, duration, response size and sanitized error. Network failures can have no HTTP status code. Date filters apply to stored check timestamps; explicit API date/time filters are useful when you need UTC precision.

Logs describe PulseAPI's monitoring requests; they do not capture every request made by your API's own users.

## 8. Create and use API keys

1. Open **API Keys** and select **Generate key**.
2. Enter a name identifying the integration.
3. Enter scopes as a JSON array: `["read"]` or `["read", "write"]`.
4. Optionally set an expiration.
5. Save and copy the plaintext key immediately into secure storage.

The plaintext key is shown once. Later lists show only its prefix, scopes, expiration and last-used time. PulseAPI stores a SHA-256 digest rather than the plaintext key. Revoking a key prevents subsequent requests using it.

Use `X-API-Key` for integration requests to PulseAPI. For example, with the local API running:

```powershell
$pulseHeaders = @{ 'X-API-Key' = '<your-key>' }
Invoke-RestMethod -Uri 'http://localhost:8000/api/v1/projects' -Headers $pulseHeaders
```

`read` permits supported read requests; `write` permits supported mutations. A key still acts within its owner's authorization. API keys cannot manage dashboard authentication/profile, other API keys or administrator routes; use a dashboard session for those actions.

These keys authenticate integrations **to PulseAPI**. To authenticate PulseAPI **to a monitored API**, configure that endpoint's request headers separately.

## 9. Configure notifications

Open **Notifications** and select **Create alert rule**.

| Setting | Options |
|---|---|
| Channel | Email or webhook. |
| Destination | An email address, or a permitted public HTTPS webhook URL. |
| Endpoint | One of your endpoints, or all your endpoints. |
| Events | JSON array containing `downtime`, `recovery`, `slow`, `repeated_failure`. |
| Repeated failure threshold | Consecutive failures needed for that alert rule. |
| Slow threshold | Response time in milliseconds needed for that rule's slow alert. |
| Rule active | Enables delivery for matching events. |

For downtime and recovery:

```json
["downtime", "recovery"]
```

Endpoint thresholds control incident creation and slow-check flags. Notification-rule thresholds control their corresponding alerts. Downtime/recovery messages relate to incident transitions. A rule scoped to all endpoints applies to its owner's endpoints, not every user's endpoints.

Delivery history shows rule, event, state, attempts and timestamp. Failed deliveries retry up to three attempts with backoff and can be retried manually. Downtime/recovery are deduplicated per incident; repeated-failure alerts are deduplicated within a continuous failure streak; slow alerts are limited to one event per endpoint/hour for a matching rule.

Webhooks receive a JSON event payload and an `Idempotency-Key` header. Receivers should deduplicate using that header. Webhook hosts must pass the same public-host restrictions as monitored targets.

Destinations are encrypted and hidden on reads. Leave the destination blank during an edit to keep it; changing the channel requires a new destination. With the local log mailer, an email delivery marked sent means it was written to the mail log, not received by an inbox. Real delivery requires SMTP and a running worker.

## 10. Profile, theme and administration

In **Settings**, edit your name or change your password. A password change requires the current password, matching confirmation and at least 12 characters including uppercase, lowercase and a number. Changing the password revokes all dashboard sessions; sign in again.

The header theme button switches the rendered light/dark scheme. The default follows the OS preference. An override is saved locally; toggling back to the current system scheme clears that override. The setting is independent of your API credentials.

Administrators additionally see user administration and platform configuration in Settings. They can update users' names/roles; user updates revoke the affected user's dashboard sessions. Administrators cannot demote their own account through this action.

Platform configuration can restrict permitted public hosts and set the response-size limit. It takes effect for subsequent outbound requests. Environment restrictions also apply, and private/reserved networks cannot be enabled. Administrators see platform-wide projects, endpoints and analytics; API keys and notification destinations remain owner-managed.

The response limit is configurable between 64 KiB and 2 MiB, capped by the deployment configuration. Responses that exceed it are aborted and recorded as failures.

## Common questions

**Why are demo endpoints paused?** They contain sample history for exploring the UI. Replace their URLs/configuration with your intended targets and activate them to collect real results.

**Why are checks not running after I open the dashboard?** The dashboard displays results. The API, scheduler and worker must be running separately.

**Why did uptime not change immediately?** A check must complete and the view must refresh. Period aggregates may change only slightly when there is substantial existing history.

**Why can I not monitor localhost or a private development service?** Monitoring deliberately permits only approved public targets as an SSRF protection. Use a suitable public health target.

**Will a browser reload sign me out?** No. Dashboard sessions use Sanctum cookies and survive reloads until the session expires or you sign out.

**Is this a paid SaaS product?** It currently provides a self-hosted SaaS-style application. Billing and paid subscriptions are not implemented; the PRO badge is a placeholder.

For startup, connection errors, mail settings and Docker troubleshooting, use [SETUP.md](SETUP.md). For API integration details, see [openapi.json](openapi.json) and the [root README](../README.md).
