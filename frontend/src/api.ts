import axios from "axios";
export const api = axios.create({
  baseURL: "/api/v1",
  timeout: 30000,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: "application/json" },
});
export async function ensureCsrfCookie() {
  await axios.get("/sanctum/csrf-cookie", {
    withCredentials: true,
    withXSRFToken: true,
  });
}
export type Row = { id: number; [key: string]: any };
export type Page = {
  data: Row[];
  current_page: number;
  last_page: number;
  total: number;
};
export async function get<T = any>(
  path: string,
  params?: Record<string, unknown>,
): Promise<T> {
  return (await api.get(path, { params })).data.data;
}
export function errorText(error: unknown): string {
  if (axios.isAxiosError(error)) {
    const data = error.response?.data;
    return data?.errors && Object.keys(data.errors).length
      ? Object.values(data.errors).flat().join(" ")
      : data?.message ||
          "Unable to reach the API. Check your connection and try again.";
  }
  return error instanceof Error ? error.message : "Something went wrong.";
}
export const date = (value?: string | null) =>
  value
    ? new Date(value).toLocaleString(undefined, {
        month: "short",
        day: "numeric",
        hour: "2-digit",
        minute: "2-digit",
      })
    : "—";
export const ms = (value?: number | null) =>
  value == null ? "—" : `${Math.round(value).toLocaleString()} ms`;
export const pct = (value?: number | null) =>
  value == null ? "No data" : `${Number(value).toFixed(2)}%`;
