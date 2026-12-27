import { lazy, Suspense } from "react";
import { Loading } from "./components";
import { AdminConfiguration } from "./AdminConfiguration";
import React, { useEffect, useMemo, useState } from "react";
import { createRoot } from "react-dom/client";
import {
  BrowserRouter,
  NavLink,
  Navigate,
  Route,
  Routes,
  useLocation,
} from "react-router-dom";
import {
  QueryClient,
  QueryClientProvider,
  useQuery,
  useQueryClient,
} from "@tanstack/react-query";
import {
  Alert,
  Button,
  Dialog,
  DialogActions,
  DialogContent,
  DialogContentText,
  DialogTitle,
  Snackbar,
  ThemeProvider,
  createTheme,
} from "@mui/material";
import axios from "axios";
import {
  Activity,
  LayoutDashboard,
  FolderKanban,
  Radio,
  ChartNoAxesCombined,
  TriangleAlert,
  ScrollText,
  KeyRound,
  Bell,
  Settings as SettingsIcon,
  Sun,
  Moon,
  LogOut,
  ArrowUpRight,
  Menu,
  ShieldCheck,
} from "lucide-react";
import { api, ensureCsrfCookie, get, type Row, type Page } from "./api";
import { Auth } from "./Auth";
const Dashboard = lazy(() =>
  import("./Dashboard").then((m) => ({ default: m.Dashboard })),
);
import { Management } from "./Management";
import { Operations } from "./Operations";
import { DataTable, Editor, Failure } from "./components";
import "./styles.css";
const queryClient = new QueryClient({
  defaultOptions: {
    queries: { retry: 1, staleTime: 10000, refetchOnWindowFocus: true },
  },
});
const navigation = [
  ["/", "Dashboard", LayoutDashboard],
  ["/projects", "Projects", FolderKanban],
  ["/endpoints", "API Endpoints", Radio],
  ["/monitoring", "Monitoring", ChartNoAxesCombined],
  ["/incidents", "Incidents", TriangleAlert],
  ["/logs", "Request Logs", ScrollText],
  ["/api-keys", "API Keys", KeyRound],
  ["/notifications", "Notifications", Bell],
  ["/settings", "Settings", SettingsIcon],
] as const;
function readTheme(): string | null { try { return localStorage.getItem("pulse-theme"); } catch { return null; } }
function App() {
  const [user, setUser] = useState<Row>();
  const [authReady, setAuthReady] = useState(false);
  const [authError, setAuthError] = useState<unknown>();
  const [preference, setPreference] = useState(readTheme);
  const [systemDark, setSystemDark] = useState(() => window.matchMedia("(prefers-color-scheme: dark)").matches);
  const dark = (preference ?? (systemDark ? "dark" : "light")) === "dark";
  function setDark(value: boolean) {
    const target = value ? "dark" : "light";
    const override = target === (systemDark ? "dark" : "light") ? null : target;
    setPreference(override);
    try { if (override) localStorage.setItem("pulse-theme", override); else localStorage.removeItem("pulse-theme"); } catch { /* Theme remains usable when storage is blocked. */ }
  }
  const [toast, setToast] = useState("");
  const [mobile, setMobile] = useState(false);
  const [logoutDialogOpen, setLogoutDialogOpen] = useState(false);
  const [logoutBusy, setLogoutBusy] = useState(false);
  const [logoutError, setLogoutError] = useState<unknown>();
  const location = useLocation();
  const theme = useMemo(
    () =>
      createTheme({
        palette: {
          mode: dark ? "dark" : "light",
          primary: { main: dark ? "#69d6ac" : "#13795c" },
          background: {
            default: dark ? "#101615" : "#f7f9f8",
            paper: dark ? "#19211e" : "#ffffff",
          },
        },
        typography: {
          fontFamily: "Inter, ui-sans-serif, system-ui, sans-serif",
          button: { textTransform: "none", fontWeight: 600, fontSize: 13 },
        },
        shape: { borderRadius: 8 },
        components: {
          MuiButton: {
            defaultProps: { disableElevation: true },
            styleOverrides: { root: { minHeight: 36 } },
          },
        },
      }),
    [dark],
  );
  useEffect(() => {
    document.documentElement.dataset.theme = dark ? "dark" : "light";
    document.querySelector('meta[name="color-scheme"]')?.setAttribute("content", preference ?? "light dark");
  }, [dark, preference]);
  useEffect(() => {
    const media = window.matchMedia("(prefers-color-scheme: dark)");
    const change = () => setSystemDark(media.matches);
    const storage = (event: StorageEvent) => { if (event.key === "pulse-theme" || event.key === null) setPreference(readTheme()); };
    media.addEventListener("change", change); window.addEventListener("storage", storage);
    return () => { media.removeEventListener("change", change); window.removeEventListener("storage", storage); };
  }, []);
  useEffect(() => {
    setMobile(false);
    document.title = `${navigation.find(([p]) => p === location.pathname)?.[1] || "Welcome"} | PulseAPI`;
    document.getElementById("content")?.focus();
  }, [location.pathname, user]);
  useEffect(() => {
    const id = api.interceptors.response.use(
      (r) => r,
      (e) => {
        if (e.response?.status === 401) {
          setUser(undefined);
          queryClient.clear();
        }
        return Promise.reject(e);
      },
    );
    return () => api.interceptors.response.eject(id);
  }, []);
  useEffect(() => {
    let active = true;
    async function restoreSession() {
      try {
        await ensureCsrfCookie();
        const response = await api.get("auth/me");
        if (active) setUser(response.data.data);
      } catch (error) {
        if (axios.isAxiosError(error) && error.response?.status === 401) {
          if (active) setUser(undefined);
        } else if (active) {
          setAuthError(error);
        }
      } finally {
        if (active) setAuthReady(true);
      }
    }
    void restoreSession();
    return () => {
      active = false;
    };
  }, []);
  function login(u: Row) {
    setAuthError(undefined);
    setUser(u);
    queryClient.clear();
  }
  async function logout() {
    setLogoutBusy(true);
    setLogoutError(undefined);
    try {
      await api.post("auth/session/logout");
      setUser(undefined);
      queryClient.clear();
      setLogoutDialogOpen(false);
    } catch (error) {
      setLogoutError(error);
    } finally {
      setLogoutBusy(false);
    }
  }
  if (!authReady) return <Loading />;
  if (authError !== undefined)
    return (
      <div className="loading">
        <Failure error={authError} />
        <Button onClick={() => window.location.reload()}>Retry</Button>
      </div>
    );
  return (
    <ThemeProvider theme={theme}>
      {!user ? (
        <Auth onLogin={login} />
      ) : (
        <div className="app-shell">
          <a className="skip-link" href="#content">
            Skip to content
          </a>
          <aside className={`sidebar ${mobile ? "is-open" : ""}`}>
            <NavLink to="/" className="brand">
              <span>
                <Activity size={22} />
              </span>
              pulse<span className="brand-light">api</span>
              <span className="pro-tag">PRO</span>
            </NavLink>
            <small className="nav-label">WORKSPACE</small>
            <nav aria-label="Primary">
              {navigation.map(([path, label, Icon], i) => (
                <React.Fragment key={path}>
                  {i === 6 && <div className="nav-divider" />}
                  <NavLink to={path} end={path === "/"}>
                    <Icon size={18} />
                    {label}
                  </NavLink>
                </React.Fragment>
              ))}
            </nav>
            <div className="sidebar-bottom">
              <div className="sidebar-tip">
                <span className="tip-icon">
                  <ShieldCheck size={18} />
                </span>
                <strong>Stay ahead of downtime</strong>
                <p>Turn signals into action with targeted alerts.</p>
                <NavLink to="/notifications">
                  Configure alerts <ArrowUpRight size={14} />
                </NavLink>
              </div>
              <div className="user-card">
                <span className="user-avatar">
                  {user.name
                    .split(" ")
                    .slice(0, 2)
                    .map((n: string) => n[0])
                    .join("")}
                </span>
                <div>
                  <strong>{user.name}</strong>
                  <small>{user.email}</small>
                </div>
                <Button
                  color="inherit"
                  aria-label="Sign out"
                  onClick={() => {
                    setLogoutError(undefined);
                    setLogoutDialogOpen(true);
                  }}
                >
                  <LogOut size={17} />
                </Button>
              </div>
            </div>
          </aside>
          <Dialog
            open={logoutDialogOpen}
            onClose={() => {
              if (!logoutBusy) {
                setLogoutDialogOpen(false);
                setLogoutError(undefined);
              }
            }}
            aria-labelledby="logout-dialog-title"
            aria-describedby="logout-dialog-description"
          >
            <DialogTitle id="logout-dialog-title">Sign out?</DialogTitle>
            <DialogContent>
              <DialogContentText id="logout-dialog-description">
                Are you sure you want to sign out of PulseAPI?
              </DialogContentText>
              {logoutError !== undefined && <Failure error={logoutError} />}
            </DialogContent>
            <DialogActions>
              <Button
                autoFocus
                disabled={logoutBusy}
                onClick={() => {
                  setLogoutDialogOpen(false);
                  setLogoutError(undefined);
                }}
              >
                Cancel
              </Button>
              <Button
                color="error"
                variant="contained"
                disabled={logoutBusy}
                onClick={logout}
              >
                {logoutBusy ? "Signing out…" : "Sign out"}
              </Button>
            </DialogActions>
          </Dialog>
          {mobile && (
            <button
              className="mobile-backdrop"
              aria-label="Close navigation"
              onClick={() => setMobile(false)}
            />
          )}
          <div className="main-shell">
            <header className="topbar">
              <div>
                <Button
                  className="menu-toggle"
                  aria-label="Toggle navigation"
                  aria-expanded={mobile}
                  onClick={() => setMobile(!mobile)}
                >
                  <Menu size={21} />
                </Button>
                <span>Workspace</span>
                <span className="breadcrumb-slash">/</span>
                <strong>
                  {navigation.find(([p]) => p === location.pathname)?.[1] ||
                    "Dashboard"}
                </strong>
              </div>
              <div>
                <span className="system-status">
                  <i />
                  API observability
                </span>
                <Button
                  color="inherit"
                  aria-label={
                    dark ? "Switch to light mode" : "Switch to dark mode"
                  }
                  onClick={() => setDark(!dark)}
                >
                  {dark ? <Sun size={18} /> : <Moon size={18} />}
                </Button>
                <NavLink
                  className="notification-link"
                  to="/notifications"
                  aria-label="Notification settings"
                >
                  <Bell size={18} />
                </NavLink>
                <span className="user-avatar small">{user.name[0]}</span>
              </div>
            </header>
            <main className="main-content">
              <Suspense fallback={<Loading />}>
                <Routes>
                  <Route path="/" element={<Dashboard />} />
                  <Route
                    path="/monitoring"
                    element={<Dashboard monitoring />}
                  />
                  {(
                    [
                      "projects",
                      "endpoints",
                      "api-keys",
                      "notifications",
                    ] as const
                  ).map((section) => (
                    <Route
                      key={section}
                      path={`/${section}`}
                      element={
                        <Management
                          key={section}
                          section={section}
                          notify={setToast}
                        />
                      }
                    />
                  ))}
                  <Route
                    path="/incidents"
                    element={<Operations key="incidents" notify={setToast} />}
                  />
                  <Route
                    path="/logs"
                    element={<Operations key="logs" logs notify={setToast} />}
                  />
                  <Route
                    path="/settings"
                    element={
                      <Settings
                        user={user}
                        setUser={setUser}
                        notify={setToast}
                      />
                    }
                  />
                  <Route path="*" element={<Navigate to="/" replace />} />
                </Routes>
              </Suspense>
              <footer className="page-footer">
                <span>
                  <Activity size={13} /> PulseAPI <span>·</span> Keep a finger
                  on the pulse.
                </span>
                <span>All times in your local timezone</span>
              </footer>
            </main>
          </div>
        </div>
      )}
      <Snackbar
        open={!!toast}
        autoHideDuration={5000}
        onClose={() => setToast("")}
        message={toast}
      />
    </ThemeProvider>
  );
}
function Settings({
  user,
  setUser,
  notify,
}: {
  user: Row;
  setUser: (u: Row) => void;
  notify: (s: string) => void;
}) {
  const [edit, setEdit] = useState(false);
  const [adminEdit, setAdminEdit] = useState<Row>();
  const client = useQueryClient();
  const users = useQuery({
    queryKey: ["admin-users"],
    queryFn: () => get<Page>("admin/users"),
    enabled: user.role_id === 2,
  });
  return (
    <>
      <div className="page-heading">
        <div>
          <div className="eyebrow">WORKSPACE / SETTINGS</div>
          <h1 id="content" tabIndex={-1}>
            Settings
          </h1>
          <p>Your profile and platform preferences.</p>
        </div>
      </div>
      <section className="panel settings-panel">
        <h2>Profile</h2>
        <div className="detail-grid">
          <div>
            Full name<strong>{user.name}</strong>
          </div>
          <div>
            Email<strong>{user.email}</strong>
          </div>
          <div>
            Role
            <strong>
              {user.role_id === 2 ? "Administrator" : "Developer"}
            </strong>
          </div>
          <div>
            Session<strong>24-hour maximum</strong>
          </div>
        </div>
        <Button variant="contained" onClick={() => setEdit(true)}>
          Edit profile
        </Button>
      </section>
      <Alert severity="info" className="section-note">
        Dashboard tokens stay in memory and are never saved in browser storage.
        Reloading requires signing in again. Changing your password signs out
        all sessions.
      </Alert>
      {edit && (
        <Editor
          title="Update profile"
          initial={user}
          fields={[
            { key: "name", label: "Full name" },
            {
              key: "current_password",
              label: "Current password (required to change password)",
              type: "password",
              required: false,
            },
            {
              key: "password",
              label: "New password (optional)",
              type: "password",
              required: false,
              hint: "At least 12 characters, uppercase, lowercase and a number.",
            },
            {
              key: "password_confirmation",
              label: "Confirm new password",
              type: "password",
              required: false,
            },
          ]}
          onClose={() => setEdit(false)}
          save={(v) => api.put("auth/profile", v)}
          done={(r) => {
            setUser(r.data.data);
            notify(
              "Profile updated. Sign in again if you changed your password.",
            );
          }}
        />
      )}
      {user.role_id === 2 && (
        <>
          <section className="panel section-note">
            <div className="panel-heading">
              <h2>User administration</h2>
            </div>
            {users.error ? (
              <Failure error={users.error} />
            ) : (
              <DataTable
                caption="Platform users"
                rows={users.data?.data || []}
                columns={[
                  { label: "Name", render: (r) => r.name },
                  { label: "Email", render: (r) => r.email },
                  {
                    label: "Role",
                    render: (r) =>
                      r.role_id === 2 ? "Administrator" : "Developer",
                  },
                ]}
                actions={(r) => (
                  <Button onClick={() => setAdminEdit(r)}>Edit user</Button>
                )}
              />
            )}
          </section>
          <AdminConfiguration notify={notify} />
          {adminEdit && (
            <Editor
              title="Edit user"
              initial={adminEdit}
              fields={[
                { key: "name", label: "Full name" },
                {
                  key: "role_id",
                  label: "Role",
                  options: [
                    { value: 1, label: "Developer" },
                    { value: 2, label: "Administrator" },
                  ],
                },
              ]}
              onClose={() => setAdminEdit(undefined)}
              save={(v) => api.patch(`admin/users/${adminEdit.id}`, v)}
              done={() => {
                client.invalidateQueries();
                notify("User updated; their active sessions were revoked.");
              }}
            />
          )}
        </>
      )}
    </>
  );
}
createRoot(document.getElementById("root")!).render(
  <React.StrictMode>
    <QueryClientProvider client={queryClient}>
      <BrowserRouter>
        <App />
      </BrowserRouter>
    </QueryClientProvider>
  </React.StrictMode>,
);
