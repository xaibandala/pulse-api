import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Button } from "@mui/material";
import { Link } from "react-router-dom";
import {
  Activity,
  ArrowUpRight,
  CheckCircle2,
  Clock3,
  Radio,
  ShieldCheck,
  ArrowRight,
  Plus,
} from "lucide-react";
import {
  AreaChart,
  Area,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  ResponsiveContainer,
} from "recharts";
import { get, ms, pct, date, type Page } from "./api";
import { DataTable, Empty, Failure, Loading, Status } from "./components";
export function Dashboard({ monitoring = false }: { monitoring?: boolean }) {
  const [days, setDays] = useState(7);
  const summary = useQuery({
    queryKey: ["dashboard", days],
    queryFn: () => get("analytics/dashboard", { days }),
    refetchInterval: 30000,
  });
  const chart = useQuery({
    queryKey: ["series", days],
    queryFn: () => get("analytics/response-time", { days }),
    refetchInterval: 30000,
  });
  const endpoints = useQuery({
    queryKey: ["dashboard-endpoints"],
    queryFn: () => get<Page>("endpoints", { per_page: 5 }),
    refetchInterval: 30000,
  });
  if (summary.isPending) return <Loading />;
  if (summary.error) return <Failure error={summary.error} />;
  const s = summary.data;
  const allPaused = s.total_endpoints > 0 && s.paused === s.total_endpoints;
  return (
    <>
      <div className="page-heading">
        <div>
          <div className="eyebrow">WORKSPACE OVERVIEW</div>
          <h1 id="content" tabIndex={-1}>
            {monitoring ? "Monitoring" : "Dashboard"}
            <span className="live-label">
              <i />
              Live
            </span>
          </h1>
          <p>A clear picture of your APIs. Every request, every heartbeat.</p>
        </div>
        <div className="heading-actions">
          <label className="sr-only" htmlFor="date-range">
            Analytics period
          </label>
          <select
            id="date-range"
            value={days}
            onChange={(e) => setDays(Number(e.target.value))}
          >
            <option value={1}>Last 24 hours</option>
            <option value={7}>Last 7 days</option>
            <option value={30}>Last 30 days</option>
            <option value={90}>Last 90 days</option>
          </select>
          <Button
            component={Link}
            to="/endpoints?new=1"
            variant="contained"
            startIcon={<Plus size={17} />}
          >
            Add endpoint
          </Button>
        </div>
      </div>
      <div className={`health-banner ${s.offline ? "degraded" : ""}`}>
        <span className="health-icon">
          {s.offline ? <Activity size={22} /> : <ShieldCheck size={22} />}
        </span>
        <div>
          <strong>
            {allPaused
              ? "Monitoring is paused"
              : s.offline
                ? `${s.offline} endpoint${s.offline > 1 ? "s" : ""} need attention`
                : s.checks
                  ? "Your APIs are in good hands"
                  : "Your monitoring workspace is ready"}
          </strong>
          <p>
            {allPaused
              ? "Resume an endpoint to collect new checks. Historical data remains available below."
              : s.offline
                ? `${s.open_incidents} open incidents. Check the timeline for the latest updates.`
                : s.checks
                  ? "All checked endpoints are operational. We’ll keep watching."
                  : "Add your first endpoint to start collecting availability and performance data."}
          </p>
        </div>
        <span className="health-note">
          <i />
          {allPaused
            ? "All endpoints paused"
            : s.checks
              ? "Monitoring active"
              : "Awaiting first check"}
        </span>
      </div>
      <div className="stats-grid">
        {[
          {
            label: "Total endpoints",
            value: s.total_endpoints,
            detail: `${s.projects} projects connected`,
            icon: <Radio size={20} />,
            tone: "",
          },
          {
            label: "Overall uptime",
            value: pct(s.uptime),
            detail: `${s.online} online · ${s.offline} offline`,
            icon: <CheckCircle2 size={20} />,
            tone: "mint",
          },
          {
            label: "Avg. response time",
            value: ms(s.average_ms),
            detail: `${s.checks.toLocaleString()} completed checks`,
            icon: <Clock3 size={20} />,
            tone: "blue",
          },
          {
            label: "Active incidents",
            value: s.open_incidents,
            detail: `${pct(s.failure_rate)} failure rate`,
            icon: <Activity size={20} />,
            tone: "amber",
          },
        ].map((c) => (
          <article className="stat-card" key={c.label}>
            <div>
              <span>{c.label}</span>
              <span className={`stat-icon ${c.tone}`}>{c.icon}</span>
            </div>
            <strong>{c.value}</strong>
            <p>{c.detail}</p>
          </article>
        ))}
      </div>
      <div className="analytics-grid">
        <section className="panel chart-panel">
          <div className="panel-heading">
            <div>
              <h2>Response time</h2>
              <p>Average latency across your monitored endpoints</p>
            </div>
            <span className="chart-legend">
              <i />
              Response time
            </span>
          </div>
          {chart.isPending ? (
            <Loading />
          ) : chart.error ? (
            <Failure error={chart.error} />
          ) : chart.data.series.length ? (
            <>
              <div
                className="chart"
                role="img"
                aria-label="Daily average response time in milliseconds"
              >
                <ResponsiveContainer width="100%" height={235}>
                  <AreaChart
                    data={chart.data.series}
                    margin={{ top: 20, right: 12, left: -8, bottom: 0 }}
                  >
                    <defs>
                      <linearGradient id="latency" x1="0" y1="0" x2="0" y2="1">
                        <stop
                          offset="0%"
                          stopColor="#21a37d"
                          stopOpacity={0.22}
                        />
                        <stop
                          offset="100%"
                          stopColor="#21a37d"
                          stopOpacity={0}
                        />
                      </linearGradient>
                    </defs>
                    <CartesianGrid
                      strokeDasharray="3 5"
                      vertical={false}
                      stroke="var(--border)"
                    />
                    <XAxis
                      dataKey="date"
                      tickFormatter={(d) =>
                        new Date(d + "T00:00:00").toLocaleDateString(
                          undefined,
                          { month: "short", day: "numeric" },
                        )
                      }
                      axisLine={false}
                      tickLine={false}
                      tick={{ fontSize: 11, fill: "var(--muted)" }}
                    />
                    <YAxis
                      unit=" ms"
                      axisLine={false}
                      tickLine={false}
                      tick={{ fontSize: 10, fill: "var(--muted)" }}
                    />
                    <Tooltip
                      contentStyle={{
                        background: "var(--panel)",
                        border: "1px solid var(--border)",
                        borderRadius: 10,
                        color: "var(--text)",
                      }}
                    />
                    <Area
                      type="monotone"
                      dataKey="average_ms"
                      name="Response time (ms)"
                      stroke="#21a37d"
                      fill="url(#latency)"
                      strokeWidth={2.5}
                    />
                  </AreaChart>
                </ResponsiveContainer>
              </div>
              <details className="chart-data">
                <summary>View chart data</summary>
                <DataTable
                  caption="Daily performance"
                  rows={chart.data.series.map((r: any, i: number) => ({
                    ...r,
                    id: i,
                  }))}
                  columns={[
                    { label: "Date", render: (r) => r.date },
                    { label: "Average", render: (r) => ms(r.average_ms) },
                    { label: "Uptime", render: (r) => pct(r.uptime) },
                    { label: "Checks", render: (r) => r.checks },
                  ]}
                />
              </details>
            </>
          ) : (
            <Empty title="Your performance story starts here">
              Response times will appear after the first monitoring check.
            </Empty>
          )}
          <div className="chart-footer">
            <span>
              Minimum <b>{ms(s.minimum_ms)}</b>
            </span>
            <span>
              Average <b>{ms(s.average_ms)}</b>
            </span>
            <span>
              Maximum <b>{ms(s.maximum_ms)}</b>
            </span>
          </div>
        </section>
        <section className="panel uptime-panel">
          <div className="panel-heading">
            <div>
              <h2>Availability</h2>
              <p>Every check counts</p>
            </div>
            <ArrowUpRight size={18} />
          </div>
          <div className="uptime-value">
            {pct(s.uptime)}
            <span>overall uptime</span>
          </div>
          <div
            className="availability-track"
            role="img"
            aria-label={`${s.online} online, ${s.offline} offline, ${s.paused} paused, ${s.unknown} unknown`}
          >
            {[
              { key: "online", count: s.online },
              { key: "offline", count: s.offline },
              { key: "paused", count: s.paused },
              { key: "unknown", count: s.unknown },
            ]
              .filter((x) => x.count)
              .map((x) => (
                <span key={x.key} className={x.key} style={{ flex: x.count }} />
              ))}
          </div>
          <ul className="availability-list">
            {[
              ["online", "Operational", s.online],
              ["offline", "Unavailable", s.offline],
              ["paused", "Paused", s.paused],
              ["unknown", "Awaiting check", s.unknown],
            ].map(([key, label, count]) => (
              <li key={key}>
                <span>
                  <i className={String(key)} />
                  {label}
                </span>
                <strong>{count}</strong>
              </li>
            ))}
          </ul>
          <Link className="text-link" to="/monitoring">
            Explore monitoring <ArrowRight size={15} />
          </Link>
        </section>
      </div>
      <section className="panel endpoints-panel">
        <div className="panel-heading">
          <div>
            <h2>
              Monitored endpoints{" "}
              <span className="count">{s.total_endpoints}</span>
            </h2>
            <p>The pulse of your connected services</p>
          </div>
          <Link className="text-link" to="/endpoints">
            View all endpoints <ArrowRight size={15} />
          </Link>
        </div>
        {endpoints.error ? (
          <Failure error={endpoints.error} />
        ) : (
          <DataTable
            caption="Monitored endpoints"
            rows={endpoints.data?.data || []}
            columns={[
              {
                label: "Endpoint",
                render: (r) => (
                  <div className="cell-name">
                    <span className="endpoint-avatar">
                      {r.name.slice(0, 1)}
                    </span>
                    <div>
                      <strong>{r.name}</strong>
                      <small>{r.url}</small>
                    </div>
                  </div>
                ),
              },
              {
                label: "Status",
                render: (r) => (
                  <Status value={r.active ? r.availability : "paused"} />
                ),
              },
              { label: "Project", render: (r) => r.project?.name },
              {
                label: "Uptime",
                render: (r) =>
                  pct(
                    r.results_count
                      ? (r.successful_checks / r.results_count) * 100
                      : null,
                  ),
              },
              {
                label: "Response time",
                render: (r) => ms(r.results_avg_response_time_ms),
              },
              { label: "Last checked", render: (r) => date(r.last_checked_at) },
            ]}
          />
        )}
      </section>
      <div className="bottom-grid">
        <section className="panel">
          <div className="panel-heading">
            <h2>Recent incidents</h2>
            <Link className="text-link" to="/incidents">
              View all <ArrowRight size={15} />
            </Link>
          </div>
          {s.recent_incidents.length ? (
            <ul className="activity-list">
              {s.recent_incidents.map((r: any) => (
                <li key={r.id}>
                  <span className={`activity-dot ${r.status}`} />
                  <div>
                    <strong>{r.title}</strong>
                    <small>{date(r.started_at)}</small>
                  </div>
                  <Status value={r.status} />
                </li>
              ))}
            </ul>
          ) : (
            <Empty title="No incidents to report">
              A quiet timeline is a good timeline.
            </Empty>
          )}
        </section>
        <section className="panel">
          <div className="panel-heading">
            <h2>Recent activity</h2>
            <Link className="text-link" to="/logs">
              View logs <ArrowRight size={15} />
            </Link>
          </div>
          {s.recent_activity.length ? (
            <ul className="activity-list">
              {s.recent_activity.map((r: any) => (
                <li key={r.id}>
                  <span
                    className={`activity-dot ${r.success ? "online" : "offline"}`}
                  />
                  <div>
                    <strong>{r.endpoint?.name}</strong>
                    <small>
                      {date(r.checked_at)} · HTTP {r.status_code || "—"}
                    </small>
                  </div>
                  <span className="mono">{ms(r.response_time_ms)}</span>
                </li>
              ))}
            </ul>
          ) : (
            <Empty title="Waiting for the first heartbeat" />
          )}
        </section>
      </div>
    </>
  );
}
