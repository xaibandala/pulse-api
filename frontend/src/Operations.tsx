import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Button } from "@mui/material";
import { Eye } from "lucide-react";
import { api, get, date, ms, type Page, type Row } from "./api";
import {
  DataTable,
  Pagination,
  Status,
  Loading,
  Failure,
  Modal,
  Editor,
} from "./components";
export function Operations({
  logs = false,
  notify,
}: {
  logs?: boolean;
  notify: (s: string) => void;
}) {
  const [page, setPage] = useState(1);
  const [filters, setFilters] = useState<Record<string, string>>({});
  const [detail, setDetail] = useState<Row>();
  const [edit, setEdit] = useState(false);
  const [error, setError] = useState<unknown>();
  const client = useQueryClient();
  const path = logs ? "logs" : "incidents";
  const query = useQuery({
    queryKey: [path, page, filters],
    queryFn: () =>
      get<Page>(path, {
        page,
        ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)),
      }),
    refetchInterval: 30000,
  });
  const columns = logs
    ? [
        {
          label: "Endpoint",
          render: (r: Row) => (
            <div>
              <strong>{r.endpoint?.name}</strong>
              <small className="method-label">{r.endpoint?.method}</small>
            </div>
          ),
        },
        {
          label: "HTTP status",
          render: (r: Row) => r.status_code || "Network error",
        },
        {
          label: "Result",
          render: (r: Row) => (
            <Status
              value={r.slow ? "slow" : r.success ? "success" : "failed"}
            />
          ),
        },
        { label: "Response time", render: (r: Row) => ms(r.response_time_ms) },
        { label: "Checked", render: (r: Row) => date(r.checked_at) },
      ]
    : [
        {
          label: "Incident",
          render: (r: Row) => (
            <div>
              <strong>{r.title}</strong>
              <small className="method-label">{r.endpoint?.name}</small>
            </div>
          ),
        },
        { label: "Status", render: (r: Row) => <Status value={r.status} /> },
        { label: "Started", render: (r: Row) => date(r.started_at) },
        { label: "Resolved", render: (r: Row) => date(r.resolved_at) },
        {
          label: "Duration",
          render: (r: Row) =>
            `${Math.max(0, Math.round(((r.resolved_at ? new Date(r.resolved_at).getTime() : Date.now()) - new Date(r.started_at).getTime()) / 60000))} min`,
        },
      ];
  function filter(key: string, value: string) {
    setFilters((f) => ({ ...f, [key]: value }));
    setPage(1);
  }
  return (
    <>
      <div className="page-heading">
        <div>
          <div className="eyebrow">
            WORKSPACE / {logs ? "REQUEST LOGS" : "INCIDENTS"}
          </div>
          <h1 id="content" tabIndex={-1}>
            {logs ? "Request logs" : "Incidents"}
          </h1>
          <p>
            {logs
              ? "Every check, with the details you need."
              : "From first signal to full recovery."}
          </p>
        </div>
      </div>
      {error !== undefined && <Failure error={error} />}
      <section className="panel">
        <div className="filters">
          {logs ? (
            <>
              <label>
                Search
                <input
                  value={filters.search || ""}
                  onChange={(e) => filter("search", e.target.value)}
                  placeholder="Endpoint name"
                />
              </label>
              <label>
                Endpoint ID
                <input
                  type="number"
                  min="1"
                  value={filters.endpoint_id || ""}
                  onChange={(e) => filter("endpoint_id", e.target.value)}
                />
              </label>
              <label>
                Status code
                <input
                  type="number"
                  min="100"
                  max="599"
                  value={filters.status_code || ""}
                  onChange={(e) => filter("status_code", e.target.value)}
                />
              </label>
              <label>
                From
                <input
                  type="date"
                  value={filters.from || ""}
                  onChange={(e) => filter("from", e.target.value)}
                />
              </label>
              <label>
                To
                <input
                  type="date"
                  value={filters.to?.slice(0, 10) || ""}
                  onChange={(e) =>
                    filter(
                      "to",
                      e.target.value ? `${e.target.value}T23:59:59` : "",
                    )
                  }
                />
              </label>
            </>
          ) : (
            <label>
              Incident status
              <select
                value={filters.status || ""}
                onChange={(e) => filter("status", e.target.value)}
              >
                <option value="">All statuses</option>
                {["investigating", "identified", "monitoring", "resolved"].map(
                  (v) => (
                    <option key={v}>{v}</option>
                  ),
                )}
              </select>
            </label>
          )}
          <Button
            onClick={() => {
              setFilters({});
              setPage(1);
            }}
          >
            Clear filters
          </Button>
        </div>
        {query.isPending ? (
          <Loading />
        ) : query.error ? (
          <Failure error={query.error} />
        ) : (
          <>
            <DataTable
              caption={logs ? "Monitoring request logs" : "Incident history"}
              columns={columns}
              rows={query.data.data}
              actions={(r) => (
                <Button
                  aria-label={`View ${logs ? "log" : "incident"} ${r.id}`}
                  onClick={async () => {
                    try {
                      setDetail(await get(`${path}/${r.id}`));
                    } catch (e) {
                      setError(e);
                    }
                  }}
                >
                  <Eye size={17} />
                </Button>
              )}
            />
            <Pagination page={query.data} onPage={setPage} />
          </>
        )}
      </section>
      {detail && !edit && (
        <Modal
          title={logs ? `Check #${detail.id}` : detail.title}
          onClose={() => setDetail(undefined)}
        >
          <div className="detail-grid">
            <div>
              Endpoint<strong>{detail.endpoint?.name}</strong>
            </div>
            <div>
              Status
              <strong>
                {logs ? detail.status_code || "Network error" : detail.status}
              </strong>
            </div>
            <div>
              {logs ? "Latency" : "Started"}
              <strong>
                {logs ? ms(detail.response_time_ms) : date(detail.started_at)}
              </strong>
            </div>
            <div>
              {logs ? "Response size" : "Resolved"}
              <strong>
                {logs
                  ? `${detail.response_size} bytes`
                  : date(detail.resolved_at)}
              </strong>
            </div>
          </div>
          <p>{detail.error || detail.error_details || "No error details."}</p>
          {!logs && (
            <>
              <h3>Incident timeline</h3>
              <ul className="timeline">
                {detail.updates?.map((u: Row) => (
                  <li key={u.id}>
                    <Status value={u.status} />
                    <p>{u.message}</p>
                    <small>{date(u.created_at)}</small>
                  </li>
                ))}
              </ul>
              {detail.status !== "resolved" && (
                <Button variant="contained" onClick={() => setEdit(true)}>
                  Update incident
                </Button>
              )}
            </>
          )}
        </Modal>
      )}
      {detail && edit && (
        <Editor
          title="Update incident"
          initial={detail}
          fields={[
            {
              key: "status",
              label: "Status",
              options: [
                "investigating",
                "identified",
                "monitoring",
                "resolved",
              ].map((value) => ({ value, label: value })),
            },
            {
              key: "message",
              label: "Timeline update",
              type: "textarea",
              required: true,
            },
          ]}
          onClose={() => {
            setEdit(false);
            setDetail(undefined);
          }}
          save={(values) => api.patch(`incidents/${detail.id}`, values)}
          done={() => {
            client.invalidateQueries();
            notify("Incident updated.");
          }}
        />
      )}
    </>
  );
}
