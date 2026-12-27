import { useState, type FormEvent } from "react";
import { Button } from "@mui/material";
import { Activity, ArrowRight, Check } from "lucide-react";
import { Link, useLocation } from "react-router-dom";
import { api, ensureCsrfCookie, type Row } from "./api";
import { Failure } from "./components";
export function Auth({
  onLogin,
}: {
  onLogin: (user: Row) => void;
}) {
  const location = useLocation();
  const reset = location.pathname === "/reset-password";
  const [mode, setMode] = useState<"login" | "register" | "forgot">(
    reset ? "forgot" : "login",
  );
  const [error, setError] = useState<unknown>();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setBusy(true);
    setError(undefined);
    const values = Object.fromEntries(new FormData(e.currentTarget));
    try {
      const query = new URLSearchParams(location.search);
      const path = reset
        ? "reset-password"
        : mode === "forgot"
          ? "forgot-password"
          : `session/${mode}`;
      await ensureCsrfCookie();
      const data = (
        await api.post(`auth/${path}`, {
          ...values,
          ...(reset
            ? { token: query.get("token"), email: query.get("email") }
            : {}),
        })
      ).data.data;
      if (data.user) onLogin(data.user);
      else setMessage(data.message);
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }
  return (
    <div className="auth-layout">
      <aside className="auth-story">
        <Link to="/" className="brand">
          <span>
            <Activity size={24} />
          </span>
          pulse<span className="brand-light">api</span>
        </Link>
        <div>
          <div className="eyebrow">OBSERVABILITY, WITHOUT THE NOISE</div>
          <h1>
            Know your APIs.
            <br />
            Before your
            <br />
            <em>users do.</em>
          </h1>
          <p>
            One workspace for uptime, performance, and the moments that matter.
          </p>
          <ul>
            {[
              "A heartbeat for every endpoint",
              "Incidents with the full picture",
              "Alerts that keep you a step ahead",
            ].map((t) => (
              <li key={t}>
                <Check size={17} />
                {t}
              </li>
            ))}
          </ul>
        </div>
        <small>BUILT FOR DEVELOPERS. READY FOR WHAT’S NEXT.</small>
      </aside>
      <main className="auth-main">
        <div className="auth-card">
          <div className="eyebrow">YOUR API COMMAND CENTER</div>
          <h2>
            {reset
              ? "Choose a new password"
              : mode === "register"
                ? "Create your workspace"
                : mode === "forgot"
                  ? "Reset your password"
                  : "Welcome back"}
          </h2>
          <p>
            {mode === "login" && !reset
              ? "Sign in to see how your APIs are doing."
              : "Keep your services connected and your team informed."}
          </p>
          {message ? (
            <div className="success-message">
              {message}
              <p>
                <Link
                  to="/"
                  onClick={() => {
                    setMode("login");
                    setMessage("");
                  }}
                >
                  Back to sign in
                </Link>
              </p>
            </div>
          ) : (
            <form onSubmit={submit} className="editor">
              {mode === "register" && (
                <div className="field">
                  <label htmlFor="name">Full name</label>
                  <input
                    id="name"
                    name="name"
                    autoComplete="name"
                    required
                    maxLength={120}
                  />
                </div>
              )}
              {!reset && (
                <div className="field">
                  <label htmlFor="email">Email address</label>
                  <input
                    id="email"
                    name="email"
                    type="email"
                    autoComplete="email"
                    required
                  />
                </div>
              )}
              {(mode !== "forgot" || reset) && (
                <div className="field">
                  <label htmlFor="password">Password</label>
                  {(mode === "register" || reset) && (
                    <small id="password-hint">
                      At least 12 characters, with uppercase, lowercase, and a
                      number.
                    </small>
                  )}
                  <input
                    id="password"
                    name="password"
                    type="password"
                    autoComplete={
                      mode === "login" && !reset
                        ? "current-password"
                        : "new-password"
                    }
                    required
                    minLength={mode === "register" || reset ? 12 : undefined}
                    aria-describedby={
                      mode === "register" || reset ? "password-hint" : undefined
                    }
                  />
                </div>
              )}
              {(mode === "register" || reset) && (
                <div className="field">
                  <label htmlFor="password_confirmation">
                    Confirm password
                  </label>
                  <input
                    id="password_confirmation"
                    name="password_confirmation"
                    type="password"
                    autoComplete="new-password"
                    required
                  />
                </div>
              )}
              {error !== undefined && <Failure error={error} />}
              <Button
                variant="contained"
                type="submit"
                disabled={busy}
                endIcon={<ArrowRight size={18} />}
              >
                {busy
                  ? "Please wait…"
                  : reset
                    ? "Save new password"
                    : mode === "register"
                      ? "Create account"
                      : mode === "forgot"
                        ? "Send reset link"
                        : "Sign in to PulseAPI"}
              </Button>
            </form>
          )}
          {!reset && (
            <div className="auth-switch">
              {mode === "login" ? (
                <>
                  <button onClick={() => setMode("forgot")}>
                    Forgot password?
                  </button>
                  <span>
                    New here?{" "}
                    <button onClick={() => setMode("register")}>
                      Create an account
                    </button>
                  </span>
                </>
              ) : (
                <button
                  onClick={() => {
                    setMode("login");
                    setError(undefined);
                    setMessage("");
                  }}
                >
                  Back to sign in
                </button>
              )}
            </div>
          )}
          <p className="auth-footnote">
            Secure monitoring. Clear insights. Less guesswork.
          </p>
        </div>
      </main>
    </div>
  );
}
