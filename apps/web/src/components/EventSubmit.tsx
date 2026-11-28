"use client";

import { useState } from "react";
import { call } from "@/lib/client";
import type { University } from "@/lib/types";

const CATEGORIES = ["concert", "sports", "talent_show", "celebration", "organization", "announcement", "competition", "other"];

export function EventSubmit({ universities }: { universities: University[] }) {
  const [msg, setMsg] = useState<string | null>(null);
  const submit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(e.currentTarget));
    const res = await call("/events", "POST", {
      ...fd,
      university_id: fd.university_id || null,
      starts_at: fd.starts_at ? new Date(String(fd.starts_at)).toISOString() : null,
    });
    setMsg(res.success ? "Submitted — it will appear once approved." : res.error?.message ?? "Could not submit.");
    if (res.success) e.currentTarget.reset();
  };
  return (
    <details className="card">
      <summary><strong>Submit an event</strong></summary>
      <form className="stack" onSubmit={submit}>
        <label>Title<input name="title" required maxLength={150} /></label>
        <label>Campus
          <select name="university_id" defaultValue=""><option value="">Multiple / off-campus</option>{universities.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}</select>
        </label>
        <label>Category<select name="category" defaultValue="other">{CATEGORIES.map((c) => <option key={c} value={c}>{c.replace("_", " ")}</option>)}</select></label>
        <label>Starts<input name="starts_at" type="datetime-local" required /></label>
        <label>Venue<input name="venue" maxLength={190} /></label>
        <label>Details<textarea name="description" rows={3} maxLength={3000} /></label>
        <button className="btn primary">Submit for review</button>
        {msg && <p className="muted" role="status">{msg}</p>}
      </form>
    </details>
  );
}
