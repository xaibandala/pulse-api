import {
  useEffect,
  useId,
  useRef,
  useState,
  type FormEvent,
  type ReactNode,
} from "react";
import { Button, Alert, CircularProgress } from "@mui/material";
import { X, ChevronLeft, ChevronRight, Inbox } from "lucide-react";
import { errorText, type Page, type Row } from "./api";
export function Status({ value }: { value: string }) {
  return (
    <span className={`status ${value}`}>
      <i />
      {value.replaceAll("_", " ")}
    </span>
  );
}
export function Loading() {
  return (
    <div className="loading">
      <CircularProgress size={24} />
      <span>Loading your workspace…</span>
    </div>
  );
}
export function Failure({ error }: { error: unknown }) {
  return <Alert severity="error">{errorText(error)}</Alert>;
}
export function Empty({
  title = "Nothing here yet",
  children,
}: {
  title?: string;
  children?: ReactNode;
}) {
  return (
    <div className="empty">
      <Inbox size={30} />
      <h3>{title}</h3>
      <p>
        {children || "Your data will appear here as monitoring checks run."}
      </p>
    </div>
  );
}
export function DataTable({
  caption,
  columns,
  rows,
  actions,
}: {
  caption: string;
  columns: { label: string; render: (r: Row) => ReactNode }[];
  rows: Row[];
  actions?: (r: Row) => ReactNode;
}) {
  return (
    <div className="table-wrap" tabIndex={0} role="region" aria-label={caption}>
      <table>
        <caption className="sr-only">{caption}</caption>
        <thead>
          <tr>
            {columns.map((c) => (
              <th scope="col" key={c.label}>
                {c.label}
              </th>
            ))}
            {actions && <th scope="col">Actions</th>}
          </tr>
        </thead>
        <tbody>
          {rows.map((r) => (
            <tr key={r.id}>
              {columns.map((c, i) =>
                i === 0 ? (
                  <th scope="row" key={c.label}>
                    {c.render(r)}
                  </th>
                ) : (
                  <td key={c.label} data-label={c.label}>
                    {c.render(r)}
                  </td>
                ),
              )}
              {actions && (
                <td data-label="Actions">
                  <div className="row-actions">{actions(r)}</div>
                </td>
              )}
            </tr>
          ))}
        </tbody>
      </table>
      {!rows.length && <Empty />}
    </div>
  );
}
export function Pagination({
  page,
  onPage,
}: {
  page?: Page;
  onPage: (p: number) => void;
}) {
  return page ? (
    <div className="pagination">
      <span>
        {page.total.toLocaleString()} results · Page {page.current_page} of{" "}
        {page.last_page}
      </span>
      <div>
        <Button
          aria-label="Previous page"
          disabled={page.current_page <= 1}
          onClick={() => onPage(page.current_page - 1)}
        >
          <ChevronLeft size={18} />
        </Button>
        <Button
          aria-label="Next page"
          disabled={page.current_page >= page.last_page}
          onClick={() => onPage(page.current_page + 1)}
        >
          <ChevronRight size={18} />
        </Button>
      </div>
    </div>
  ) : null;
}
export function Modal({
  title,
  children,
  onClose,
}: {
  title: string;
  children: ReactNode;
  onClose: () => void;
}) {
  const ref = useRef<HTMLDialogElement>(null);
  const id = useId();
  useEffect(() => {
    ref.current?.showModal();
    const el = ref.current;
    return () => {
      el?.close();
    };
  }, []);
  return (
    <dialog ref={ref} className="modal" aria-labelledby={id} onCancel={onClose}>
      <div className="modal-heading">
        <h2 id={id}>{title}</h2>
        <Button aria-label="Close dialog" onClick={onClose}>
          <X size={20} />
        </Button>
      </div>
      {children}
    </dialog>
  );
}
export type Field = {
  key: string;
  label: string;
  type?: string;
  options?: { value: string | number; label: string }[];
  default?: any;
  required?: boolean;
  hint?: string;
  min?: number;
  max?: number;
};
export function Editor({
  title,
  fields,
  initial,
  save,
  onClose,
  done,
}: {
  title: string;
  fields: Field[];
  initial?: Row;
  save: (values: any) => Promise<unknown>;
  onClose: () => void;
  done: (value: any) => void;
}) {
  const [error, setError] = useState<unknown>();
  const [busy, setBusy] = useState(false);
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    setError(undefined);
    setBusy(true);
    try {
      const data = new FormData(e.currentTarget);
      const values: Record<string, any> = {};
      for (const f of fields) {
        const raw = data.get(f.key);
        if (f.type === "checkbox") values[f.key] = raw === "on";
        else if (f.type === "json") {
          if (String(raw).trim()) values[f.key] = JSON.parse(String(raw));
        } else if (f.type === "number")
          values[f.key] = raw === "" ? null : Number(raw);
        else if (f.type === "secret" && initial && !String(raw).trim())
          continue;
        else values[f.key] = raw === "" ? null : raw;
      }
      done(await save(values));
      onClose();
    } catch (err) {
      setError(err);
    } finally {
      setBusy(false);
    }
  }
  return (
    <Modal title={title} onClose={onClose}>
      <form onSubmit={submit} className="editor">
        {fields.map((f) => {
          const value = initial?.[f.key] ?? f.default ?? "";
          const id = `edit-${f.key}`;
          return (
            <div
              className={`field ${f.type === "checkbox" ? "check-field" : ""}`}
              key={f.key}
            >
              <label htmlFor={id}>{f.label}</label>
              {f.hint && <small id={`${id}-hint`}>{f.hint}</small>}
              {f.options ? (
                <select
                  id={id}
                  name={f.key}
                  defaultValue={value}
                  required={f.required !== false}
                >
                  {f.options.map((o) => (
                    <option value={o.value} key={o.value}>
                      {o.label}
                    </option>
                  ))}
                </select>
              ) : f.type === "textarea" || f.type === "json" ? (
                <textarea
                  id={id}
                  name={f.key}
                  rows={3}
                  defaultValue={
                    f.type === "json" && typeof value !== "string"
                      ? JSON.stringify(value, null, 2)
                      : value
                  }
                  required={f.required}
                  aria-describedby={f.hint ? `${id}-hint` : undefined}
                />
              ) : f.type === "checkbox" ? (
                <input
                  id={id}
                  type="checkbox"
                  name={f.key}
                  defaultChecked={!!value}
                />
              ) : (
                <input
                  id={id}
                  name={f.key}
                  type={f.type === "secret" ? "text" : f.type || "text"}
                  defaultValue={value}
                  required={
                    f.required !== false && !(f.type === "secret" && initial)
                  }
                  min={f.min}
                  max={f.max}
                  aria-describedby={f.hint ? `${id}-hint` : undefined}
                />
              )}
            </div>
          );
        })}
        {error !== undefined && <Failure error={error} />}
        <div className="form-actions">
          <Button color="inherit" onClick={onClose}>
            Cancel
          </Button>
          <Button
            variant="contained"
            type="submit"
            disabled={
              busy ||
              fields.some(
                (f) => f.options && f.required !== false && !f.options.length,
              )
            }
          >
            {busy ? "Saving…" : "Save changes"}
          </Button>
        </div>
      </form>
    </Modal>
  );
}
