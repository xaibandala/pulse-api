import { useState } from "react";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Button } from "@mui/material";
import { api, get } from "./api";
import { Editor, Failure } from "./components";
export function AdminConfiguration({
  notify,
}: {
  notify: (s: string) => void;
}) {
  const [edit, setEdit] = useState(false);
  const client = useQueryClient();
  const config = useQuery({
    queryKey: ["admin-config"],
    queryFn: () => get("admin/configuration"),
  });
  return (
    <section className="panel settings-panel section-note">
      <h2>System configuration</h2>
      <p className="section-note">
        Apply public host restrictions and response limits immediately.
        Environment restrictions are also enforced; private networks always
        remain blocked.
      </p>
      {config.error ? (
        <Failure error={config.error} />
      ) : (
        config.data && (
          <>
            <div className="detail-grid">
              <div>
                Platform permitted hosts
                <strong>{config.data.allowed_hosts.join(", ")}</strong>
              </div>
              <div>
                Environment permitted hosts
                <strong>
                  {config.data.environment_allowed_hosts.join(", ")}
                </strong>
              </div>
              <div>
                Response limit
                <strong>{config.data.max_response_bytes / 1024} KB</strong>
              </div>
              <div>
                Minimum check interval
                <strong>{config.data.minimum_interval_seconds}s</strong>
              </div>
            </div>
            <Button variant="outlined" onClick={() => setEdit(true)}>
              Edit system configuration
            </Button>
          </>
        )
      )}
      {edit && (
        <Editor
          title="System configuration"
          initial={{ id: 0, ...config.data }}
          fields={[
            {
              key: "allowed_hosts",
              label: "Permitted public hosts (JSON array)",
              type: "json",
              hint: 'Use ["*"] for all public targets or exact lowercase hostnames. Private IPs are always blocked.',
            },
            {
              key: "max_response_bytes",
              label: "Maximum response size (bytes)",
              type: "number",
              min: 65536,
              max: 2097152,
            },
          ]}
          onClose={() => setEdit(false)}
          save={(v) => api.put("admin/configuration", v)}
          done={() => {
            client.invalidateQueries();
            notify("System configuration updated.");
          }}
        />
      )}
    </section>
  );
}
