# Architecture and ERD

React/TypeScript/Vite uses Axios and TanStack Query against `/api/v1`. Laravel 12 handles validation, Sanctum sessions, resource authorization and JSON serialization. Controllers use Eloquent for routine CRUD and services for monitoring and delivery. MySQL stores durable state. Redis coordinates cache, queue jobs and scheduler locks. A minute scheduler reserves due endpoints before dispatch. Monitoring jobs lock endpoints, pin validated public DNS answers with cURL, disable redirects, persist results and reconcile incidents transactionally. Notification jobs deliver outside the monitoring transaction.

```mermaid
flowchart LR
  Browser[React dashboard] --> API[Laravel API]
  API --> DB[(MySQL)]
  Scheduler --> Queue[(Redis)]
  API --> Queue
  Queue --> Worker[Queue worker]
  Worker --> Guard[Public target policy / DNS pinning]
  Guard --> Targets[Public API / webhook]
  Worker --> DB
  Worker --> Mail[SMTP]
```

```mermaid
erDiagram
  roles ||--o{ users : assigns
  users ||--o{ projects : owns
  projects ||--o{ api_endpoints : contains
  api_endpoints ||--o{ monitoring_results : records
  api_endpoints ||--o{ incidents : affects
  incidents ||--o{ incident_updates : tracks
  users ||--o{ api_keys : owns
  users ||--o{ personal_access_tokens : authenticates
  users ||--o{ notification_configurations : configures
  notification_configurations ||--o{ notification_logs : delivers
  users ||--o{ audit_logs : performs
```

Foreign keys enforce relationships; owner/time, endpoint/time, due-time and open-incident indexes support bounded queries. Endpoint secrets are encrypted at rest; monitoring results contain no bodies or headers. Keys use digests. API authorization scopes and tenant ownership are separate checks. Dates are stored in UTC and displayed in the browser timezone.

## Deployment
Nginx serves the frontend and proxies API calls to Laravel. PHP-FPM runs API code; separate containers run queue workers and scheduler. Health checks gate MySQL/Redis startup. Migrations are an explicit release command, never a race on every container startup. Back up MySQL, rotate application and API keys, configure SMTP, supervise queues, prune logs and monitor failed jobs before live use.
