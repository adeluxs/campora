"use client";

import Link from "next/link";
import { useState } from "react";
import { call } from "@/lib/client";
import type { Comment } from "@/lib/types";
import { Avatar } from "./Avatar";

export function Comments({ videoId, initial, cursor: c0, signedIn }: { videoId: string; initial: Comment[]; cursor: string | null; signedIn: boolean }) {
  const [items, setItems] = useState(initial);
  const [cursor, setCursor] = useState(c0);
  const [body, setBody] = useState("");
  const [error, setError] = useState<string | null>(null);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!body.trim()) return;
    setError(null);
    const res = await call<Comment>(`/videos/${videoId}/comments`, "POST", { body });
    if (res.success) { setItems((i) => [res.data, ...i]); setBody(""); } else setError(res.error?.message ?? "Could not post comment.");
  };

  const more = async () => {
    if (!cursor) return;
    const res = await call<Comment[]>(`/videos/${videoId}/comments?cursor=${encodeURIComponent(cursor)}`);
    if (res.success) { setItems((i) => [...i, ...res.data]); setCursor(res.meta?.next_cursor ?? null); }
  };

  const report = async (id: string) => {
    const res = await call("/reports", "POST", { type: "comment", id, reason: "harassment" });
    if (res.success) alertReported();
  };

  return (
    <div className="comments">
      {signedIn ? (
        <form onSubmit={submit} className="comment-form">
          <input value={body} onChange={(e) => setBody(e.target.value)} maxLength={1000} placeholder="Add a comment…" aria-label="Add a comment" />
          <button className="btn primary" disabled={!body.trim()}>Post</button>
        </form>
      ) : (
        <p className="muted"><Link href={`/login?next=/v/${videoId}`}>Log in</Link> to join the conversation.</p>
      )}
      {error && <p className="error" role="alert">{error}</p>}
      <ul>
        {items.map((c) => (
          <li key={c.id}>
            <Avatar user={c.author} size={32} />
            <div>
              <Link href={`/u/${c.author.username}`}><strong>@{c.author.username}</strong></Link>
              <p>{c.body ?? <em className="muted">This comment was hidden.</em>}</p>
              <span className="muted small">{new Date(c.created_at).toLocaleDateString()}{c.replies_count ? ` · ${c.replies_count} replies` : ""}
                {signedIn && c.body && <button className="link-btn small" onClick={() => report(c.id)}>Report</button>}
              </span>
            </div>
          </li>
        ))}
      </ul>
      {cursor && <button className="btn block" onClick={more}>More comments</button>}
    </div>
  );
}

function alertReported() {
  const el = document.createElement("div");
  el.className = "toast";
  el.textContent = "Thanks — our moderators will review it.";
  document.body.appendChild(el);
  setTimeout(() => el.remove(), 3000);
}
