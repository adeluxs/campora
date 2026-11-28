"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { call } from "@/lib/client";

export type Field = {
  name: string;
  label: string;
  type?: "text" | "number" | "textarea" | "select" | "datetime-local" | "checkbox";
  options?: { value: string; label: string }[];
  required?: boolean;
  defaultValue?: string;
  placeholder?: string;
};

type Props = {
  path: string;
  method?: string;
  label: string;
  variant?: "primary" | "danger" | "plain";
  fields?: Field[];
  body?: Record<string, unknown>;
  /** Transform collected form values before sending. */
  transform?: "csv-domains" | "datetimes" | "role";
  confirm?: string;
};

/** A button (optionally with an inline form) that calls the admin API through the proxy and refreshes the page. */
export function AdminAction({ path, method = "POST", label, variant = "plain", fields, body, transform, confirm }: Props) {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const run = async (values: Record<string, unknown> = {}) => {
    if (confirm && !window.confirm(confirm)) return;
    setBusy(true);
    setError(null);
    let payload: Record<string, unknown> = { ...body, ...values };
    if (transform === "csv-domains") {
      payload.email_domains = String(payload.email_domains ?? "").split(",").map((d) => d.trim().toLowerCase()).filter(Boolean);
      payload.is_active = payload.is_active === "on" || payload.is_active === true;
    }
    if (transform === "datetimes") {
      for (const k of ["starts_at", "ends_at"]) if (payload[k]) payload[k] = new Date(String(payload[k])).toISOString();
      payload.students_only = payload.students_only === "on";
      if (!payload.eligible_university_ids) delete payload.eligible_university_ids;
    }
    if (transform === "role") {
      payload = { roles: payload.role === "none" ? [] : [{ name: payload.role }] };
    }
    for (const [k, v] of Object.entries(payload)) if (v === "") payload[k] = null;
    const res = await call(path, method, Object.keys(payload).length ? payload : undefined);
    setBusy(false);
    if (!res.success) {
      const fieldMsg = res.error?.fields ? Object.values(res.error.fields)[0]?.[0] : null;
      return setError(fieldMsg ?? res.error?.message ?? "Action failed");
    }
    setOpen(false);
    router.refresh();
  };

  const cls = variant === "primary" ? "btn primary" : variant === "danger" ? "btn danger" : "btn";

  if (!fields?.length) {
    return (
      <span className="admin-action">
        <button className={cls} disabled={busy} onClick={() => run()}>{busy ? "…" : label}</button>
        {error && <span className="error small">{error}</span>}
      </span>
    );
  }

  return (
    <span className="admin-action">
      {!open && <button className={cls} onClick={() => setOpen(true)}>{label}</button>}
      {open && (
        <form
          className="admin-form"
          onSubmit={(e) => {
            e.preventDefault();
            run(Object.fromEntries(new FormData(e.currentTarget)));
          }}
        >
          {fields.map((f) => (
            <label key={f.name} className={f.type === "checkbox" ? "check" : undefined}>
              {f.type !== "checkbox" && f.label}
              {f.type === "select" ? (
                <select name={f.name} required={f.required} defaultValue={f.defaultValue ?? ""}>
                  {!f.required && <option value="">—</option>}
                  {f.options?.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                </select>
              ) : f.type === "textarea" ? (
                <textarea name={f.name} required={f.required} defaultValue={f.defaultValue} rows={3} placeholder={f.placeholder} />
              ) : f.type === "checkbox" ? (
                <><input type="checkbox" name={f.name} defaultChecked={f.defaultValue === "true"} /> {f.label}</>
              ) : (
                <input name={f.name} type={f.type ?? "text"} required={f.required} defaultValue={f.defaultValue} placeholder={f.placeholder} />
              )}
            </label>
          ))}
          <span className="row">
            <button className={cls} disabled={busy}>{busy ? "Saving…" : label}</button>
            <button type="button" className="btn" onClick={() => setOpen(false)}>Cancel</button>
          </span>
          {error && <span className="error small">{error}</span>}
        </form>
      )}
    </span>
  );
}
