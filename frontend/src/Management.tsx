import { useEffect, useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Button, Alert } from "@mui/material";
import {
  Plus,
  Play,
  Pencil,
  Trash2,
  Eye,
  Copy,
  Folder,
  ArrowUpRight,
  Search,
} from "lucide-react";
import { useSearchParams } from "react-router-dom";
import { api, get, ms, pct, date, errorText, type Page, type Row } from "./api";
import {
  DataTable,
  Editor,
  Modal,
  Pagination,
  Status,
  Loading,
  Failure,
  type Field,
} from "./components";

async function all(path: string) {
  const rows: Row[] = [];
  let page = 1;
  let response: Page;
  do {
    response = await get<Page>(path, { per_page: 100, page });
    rows.push(...response.data);
    page++;
  } while (page <= response.last_page);
  return rows;
}
const options = (values: string[]) =>
  values.map((value) => ({ value, label: value.replaceAll("_", " ") }));
const numeric = (
  key: string,
  label: string,
  value: number,
  min: number,
  max: number,
): Field => ({ key, label, type: "number", default: value, min, max });
const projectFields: Field[] = [
  { key: "name", label: "Project name" },
  {
    key: "description",
    label: "Description",
    type: "textarea",
    required: false,
  },
  {
    key: "environment",
    label: "Environment",
    options: options(["production", "staging", "development"]),
    default: "production",
  },
];

export function Management({
  section,
  notify,
}: {
  section: "projects" | "endpoints" | "api-keys" | "notifications";
  notify: (s: string) => void;
}) {
  const client = useQueryClient();
  const [searchParams, setSearchParams] = useSearchParams();
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [edit, setEdit] = useState<Row | null | undefined>();
  const [remove, setRemove] = useState<Row>();
  const [detail, setDetail] = useState<Row>();
  const [secret, setSecret] = useState<string>();
  const [error, setError] = useState<unknown>();
  const path =
    section === "notifications" ? "notifications/configurations" : section;
  const data = useQuery({
    queryKey: ["manage", section, page, search],
    queryFn: () => get<Page>(path, { page, search }),
    refetchInterval: section === "endpoints" ? 30000 : false,
  });
  const projects = useQuery({
    queryKey: ["project-options"],
    queryFn: () => all("projects"),
    enabled: section === "endpoints",
  });
  const endpointOptions = useQuery({
    queryKey: ["endpoint-options"],
    queryFn: () => all("endpoints"),
    enabled: section === "notifications",
  });
  useEffect(() => {
    setPage(1);
    setSearch("");
    setEdit(undefined);
    setDetail(undefined);
  }, [section]);
  useEffect(() => {
    if (searchParams.get("new") === "1") {
      setEdit(null);
      setSearchParams({}, { replace: true });
    }
  }, [searchParams, setSearchParams]);
  async function act(fn: () => Promise<unknown>, message: string) {
    try {
      await fn();
      await client.invalidateQueries();
      notify(message);
    } catch (e) {
      setError(e);
    }
  }
  const fields: Field[] =
    section === "projects"
      ? projectFields
      : section === "endpoints"
        ? [
            { key: "name", label: "Endpoint name" },
            {
              key: "project_id",
              label: "Project",
              options: (projects.data || []).map((p) => ({
                value: p.id,
                label: `${p.name} · ${p.environment}`,
              })),
            },
            {
              key: "url",
              label: "Public endpoint URL",
              type: "url",
              hint: "HTTP/HTTPS, ports 80 or 443. Credentials in URLs and private networks are blocked.",
            },
            {
              key: "method",
              label: "HTTP method",
              options: options(["GET", "POST", "PUT", "PATCH", "DELETE"]),
              default: "GET",
            },
            {
              key: "headers",
              label: "Request headers (JSON)",
              type: "json",
              required: false,
              hint: edit
                ? "Leave blank to keep existing encrypted headers. Use {} to clear."
                : 'Example: {"Accept":"application/json"}. Stored encrypted.',
            },
            {
              key: "body",
              label: "Request body",
              type: "secret",
              required: false,
              hint: edit
                ? "Leave blank to keep the existing encrypted body."
                : "Optional raw body. Set Content-Type in headers when needed.",
            },
            numeric("expected_status", "Expected HTTP status", 200, 100, 599),
            numeric(
              "interval_seconds",
              "Check interval (seconds)",
              300,
              60,
              86400,
            ),
            numeric("timeout_seconds", "Timeout (seconds)", 10, 1, 30),
            numeric("failure_threshold", "Failures before incident", 3, 1, 20),
            numeric(
              "slow_threshold_ms",
              "Slow threshold (milliseconds)",
              1000,
              1,
              30000,
            ),
            {
              key: "active",
              label: "Monitoring active",
              type: "checkbox",
              default: true,
            },
          ]
        : section === "api-keys"
          ? [
              { key: "name", label: "Key name" },
              {
                key: "scopes",
                label: "Scopes (JSON array)",
                type: "json",
                default: ["read"],
                hint: 'Allowed scopes: read, write. Example: ["read","write"]',
              },
              {
                key: "expires_at",
                label: "Expiration",
                type: "datetime-local",
                required: false,
              },
            ]
          : [
              { key: "name", label: "Alert rule name" },
              {
                key: "channel",
                label: "Channel",
                options: options(["email", "webhook"]),
                default: "email",
              },
              {
                key: "destination",
                label: "Email or HTTPS webhook URL",
                type: "secret",
                hint: edit
                  ? "Leave blank to keep the encrypted destination."
                  : "Webhook destinations must resolve to a public HTTPS address.",
              },
              {
                key: "api_endpoint_id",
                label: "Endpoint",
                options: [
                  { value: "", label: "All my endpoints" },
                  ...(endpointOptions.data || []).map((e) => ({
                    value: e.id,
                    label: e.name,
                  })),
                ],
                required: false,
              },
              {
                key: "events",
                label: "Events (JSON array)",
                type: "json",
                default: ["downtime", "recovery"],
                hint: "downtime, recovery, slow, repeated_failure",
              },
              numeric(
                "failure_threshold",
                "Repeated failure threshold",
                3,
                1,
                20,
              ),
              numeric(
                "slow_threshold_ms",
                "Slow threshold (ms)",
                1000,
                1,
                30000,
              ),
              {
                key: "active",
                label: "Rule active",
                type: "checkbox",
                default: true,
              },
            ];
  const labels = {
    projects: [
      "Projects",
      "Organize your APIs by application and environment.",
      "Create project",
    ],
    endpoints: [
      "API Endpoints",
      "Every endpoint. One source of truth.",
      "Add endpoint",
    ],
    "api-keys": [
      "API Keys",
      "Secure, scoped access to your monitoring workspace.",
      "Generate key",
    ],
    notifications: [
      "Notifications",
      "Get the right signal, at the right moment.",
      "Create alert rule",
    ],
  }[section];
  const columns =
    section === "projects"
      ? [
          {
            label: "Project",
            render: (r: Row) => (
              <div className="cell-name">
                <span className="endpoint-avatar">
                  <Folder size={18} />
                </span>
                <div>
                  <strong>{r.name}</strong>
                  <small>{r.description || "No description"}</small>
                </div>
              </div>
            ),
          },
          {
            label: "Environment",
            render: (r: Row) => (
              <span className="environment">{r.environment}</span>
            ),
          },
          { label: "Endpoints", render: (r: Row) => r.endpoints_count },
          { label: "Created", render: (r: Row) => date(r.created_at) },
        ]
      : section === "endpoints"
        ? [
            {
              label: "Endpoint",
              render: (r: Row) => (
                <div className="cell-name">
                  <span className="method">{r.method}</span>
                  <div>
                    <strong>{r.name}</strong>
                    <small>{r.url}</small>
                  </div>
                </div>
              ),
            },
            {
              label: "Status",
              render: (r: Row) => (
                <Status value={r.active ? r.availability : "paused"} />
              ),
            },
            { label: "Project", render: (r: Row) => r.project?.name },
            {
              label: "Uptime",
              render: (r: Row) =>
                pct(
                  r.results_count
                    ? (r.successful_checks / r.results_count) * 100
                    : null,
                ),
            },
            {
              label: "Latency",
              render: (r: Row) => ms(r.results_avg_response_time_ms),
            },
            { label: "Interval", render: (r: Row) => `${r.interval_seconds}s` },
          ]
        : section === "api-keys"
          ? [
              { label: "Name", render: (r: Row) => r.name },
              {
                label: "Key",
                render: (r: Row) => <code>{r.prefix}••••••••</code>,
              },
              { label: "Scopes", render: (r: Row) => r.scopes.join(", ") },
              {
                label: "Expires",
                render: (r: Row) =>
                  r.expires_at ? date(r.expires_at) : "Never",
              },
              { label: "Last used", render: (r: Row) => date(r.last_used_at) },
            ]
          : [
              { label: "Rule", render: (r: Row) => r.name },
              { label: "Channel", render: (r: Row) => r.channel },
              {
                label: "Endpoint",
                render: (r: Row) => r.endpoint?.name || "All my endpoints",
              },
              {
                label: "Events",
                render: (r: Row) => r.events.join(", ").replaceAll("_", " "),
              },
              {
                label: "Status",
                render: (r: Row) => (
                  <Status value={r.active ? "active" : "paused"} />
                ),
              },
            ];
  return (
    <>
      <div className="page-heading">
        <div>
          <div className="eyebrow">WORKSPACE / {labels[0].toUpperCase()}</div>
          <h1 id="content" tabIndex={-1}>
            {labels[0]}
          </h1>
          <p>{labels[1]}</p>
        </div>
        <Button
          variant="contained"
          startIcon={<Plus size={17} />}
          onClick={() => setEdit(null)}
          disabled={
            section === "endpoints" &&
            (projects.isPending || !!projects.error || !projects.data?.length)
          }
        >
          {labels[2]}
        </Button>
      </div>
      {error !== undefined && <Failure error={error} />}
      {section === "endpoints" &&
        projects.isSuccess &&
        !projects.data.length && (
          <Alert severity="info" className="section-note">
            Create a project in Projects before adding your first endpoint.
          </Alert>
        )}
      {section === "endpoints" && projects.isError && (
        <Failure error={projects.error} />
      )}
      <section className="panel">
        <div className="panel-heading">
          <h2>
            {section === "notifications"
              ? "Alert configurations"
              : `All ${labels[0].toLowerCase()}`}{" "}
            <span className="count">{data.data?.total ?? 0}</span>
          </h2>
          {section === "endpoints" && (
            <div className="search-box">
              <Search size={16} />
              <label className="sr-only" htmlFor="endpoint-search">
                Search endpoints
              </label>
              <input
                id="endpoint-search"
                placeholder="Search endpoints…"
                value={search}
                onChange={(e) => {
                  setSearch(e.target.value);
                  setPage(1);
                }}
              />
            </div>
          )}
        </div>
        {data.isPending ? (
          <Loading />
        ) : data.error ? (
          <Failure error={data.error} />
        ) : (
          <>
            <DataTable
              caption={labels[0]}
              columns={columns}
              rows={data.data.data}
              actions={(r) => (
                <>
                  {section === "projects" && (
                    <Button
                      aria-label={`View ${r.name}`}
                      onClick={() =>
                        act(
                          async () => setDetail(await get(`projects/${r.id}`)),
                          "Project loaded",
                        )
                      }
                    >
                      <Eye size={16} />
                    </Button>
                  )}
                  {section === "endpoints" && (
                    <Button
                      aria-label={`Test ${r.name}`}
                      disabled={!r.active}
                      onClick={() =>
                        act(
                          () => api.post(`endpoints/${r.id}/test`),
                          "Check queued. Results will refresh automatically.",
                        )
                      }
                    >
                      <Play size={16} />
                    </Button>
                  )}
                  {section !== "api-keys" && (
                    <Button
                      aria-label={`Edit ${r.name}`}
                      onClick={() => setEdit(r)}
                    >
                      <Pencil size={16} />
                    </Button>
                  )}
                  <Button
                    color="error"
                    aria-label={`${section === "api-keys" ? "Revoke" : "Delete"} ${r.name}`}
                    onClick={() => setRemove(r)}
                  >
                    <Trash2 size={16} />
                  </Button>
                </>
              )}
            />
            <Pagination page={data.data} onPage={setPage} />
          </>
        )}
      </section>
      {section === "api-keys" && (
        <Alert severity="info" className="section-note">
          Keys are shown once and stored as hashes. Use the X-API-Key header.
          Dashboard account management requires a signed-in session.
        </Alert>
      )}
      {edit !== undefined && (
        <Editor
          title={`${edit ? "Edit" : labels[2]}${edit ? ` ${edit.name}` : ""}`}
          fields={fields}
          initial={edit || undefined}
          onClose={() => setEdit(undefined)}
          done={(result) => {
            client.invalidateQueries();
            if (result?.data?.data?.plain_text_key)
              setSecret(result.data.data.plain_text_key);
            notify("Saved successfully.");
          }}
          save={(values) => {
            if (values.expires_at)
              values.expires_at = new Date(values.expires_at).toISOString();
            if (values.project_id)
              values.project_id = Number(values.project_id);
            if (values.api_endpoint_id)
              values.api_endpoint_id = Number(values.api_endpoint_id);
            return edit
              ? api.put(`${path}/${edit.id}`, values)
              : api.post(path, values);
          }}
        />
      )}
      {remove && (
        <Modal
          title={`${section === "api-keys" ? "Revoke key" : "Delete resource"}?`}
          onClose={() => setRemove(undefined)}
        >
          <p>
            Remove <strong>{remove.name}</strong>?{" "}
            {section === "projects"
              ? "All endpoints, results, and incidents in this project will also be deleted."
              : "This action cannot be undone."}
          </p>
          <div className="form-actions">
            <Button onClick={() => setRemove(undefined)}>Cancel</Button>
            <Button
              color="error"
              variant="contained"
              onClick={() => {
                const id = remove.id;
                setRemove(undefined);
                act(() => api.delete(`${path}/${id}`), "Removed successfully.");
              }}
            >
              Confirm {section === "api-keys" ? "revocation" : "deletion"}
            </Button>
          </div>
        </Modal>
      )}
      {secret && (
        <Modal
          title="Copy your new API key"
          onClose={() => setSecret(undefined)}
        >
          <Alert severity="warning">
            This key will only be shown once. Store it securely.
          </Alert>
          <pre className="secret-value">{secret}</pre>
          <Button
            startIcon={<Copy size={16} />}
            onClick={() =>
              act(() => navigator.clipboard.writeText(secret), "Key copied.")
            }
          >
            Copy key
          </Button>
        </Modal>
      )}
      {detail && (
        <Modal title={detail.name} onClose={() => setDetail(undefined)}>
          <p>{detail.description}</p>
          <div className="detail-grid">
            <div>
              Environment<strong>{detail.environment}</strong>
            </div>
            <div>
              Uptime<strong>{pct(detail.analytics?.uptime)}</strong>
            </div>
            <div>
              Average latency<strong>{ms(detail.analytics?.average_ms)}</strong>
            </div>
            <div>
              Checks<strong>{detail.analytics?.checks}</strong>
            </div>
          </div>
          <DataTable
            caption="Project endpoints"
            rows={detail.endpoints || []}
            columns={[
              { label: "Endpoint", render: (r) => r.name },
              {
                label: "Status",
                render: (r) => (
                  <Status value={r.active ? r.availability : "paused"} />
                ),
              },
            ]}
          />
        </Modal>
      )}
      {section === "notifications" && <DeliveryHistory notify={notify} />}
    </>
  );
}
function DeliveryHistory({ notify }: { notify: (s: string) => void }) {
  const [page, setPage] = useState(1);
  const [error, setError] = useState<unknown>();
  const client = useQueryClient();
  const query = useQuery({
    queryKey: ["deliveries", page],
    queryFn: () => get<Page>("notifications", { page }),
    refetchInterval: 30000,
  });
  return (
    <section className="panel section-note">
      <div className="panel-heading">
        <h2>Delivery history</h2>
      </div>
      {error !== undefined && <Failure error={error} />}{" "}
      {query.error ? (
        <Failure error={query.error} />
      ) : (
        <DataTable
          caption="Notification deliveries"
          rows={query.data?.data || []}
          columns={[
            { label: "Rule", render: (r) => r.configuration?.name },
            { label: "Event", render: (r) => r.payload.event },
            { label: "Status", render: (r) => <Status value={r.status} /> },
            { label: "Attempts", render: (r) => r.attempts },
            { label: "Timestamp", render: (r) => date(r.created_at) },
          ]}
          actions={(r) =>
            r.status === "failed" && (
              <Button
                onClick={async () => {
                  try {
                    await api.post(`notifications/${r.id}/retry`);
                    client.invalidateQueries();
                    notify("Retry queued.");
                  } catch (e) {
                    setError(e);
                  }
                }}
              >
                Retry
              </Button>
            )
          }
        />
      )}
      <Pagination page={query.data} onPage={setPage} />
    </section>
  );
}
