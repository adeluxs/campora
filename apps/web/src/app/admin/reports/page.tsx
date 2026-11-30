import Link from "next/link";
import { AdminAction } from "@/components/admin/AdminAction";
import { api } from "@/lib/api";

type Target = { id?: string; username?: string; caption?: string | null; body?: string | null; author?: { username: string }; creator?: { username: string }; playback?: { thumbnail_url: string | null }; status?: string };
type Report = { id: string; reason: string; details: string | null; priority: string; status: string; reporter: string | null; target_type: string; target: Target | null; open_reports_on_target: number; created_at: string };

export const metadata = { title: "Reports" };

export default async function Reports({ searchParams }: { searchParams: Promise<{ status?: string; type?: string }> }) {
  const sp = await searchParams;
  const status = ["open", "actioned", "dismissed"].includes(sp.status ?? "") ? sp.status! : "open";
  const type = ["video", "comment", "user"].includes(sp.type ?? "") ? sp.type : undefined;
  const res = await api<Report[]>(`/admin/reports?status=${status}${type ? `&type=${type}` : ""}`);
  return (
    <div className="stack-lg">
      <h1>Reports</h1>
      <nav className="pill-row">
        {["open", "actioned", "dismissed"].map((s) => <Link key={s} href={`?status=${s}`} className={s === status ? "pill active" : "pill"}>{s}</Link>)}
        <span className="muted">·</span>
        {["video", "comment", "user"].map((t) => <Link key={t} href={`?status=${status}&type=${t}`} className={t === type ? "pill active" : "pill"}>{t}s</Link>)}
      </nav>
      <div className="queue">
        {res.data.map((r) => (
          <article key={r.id} className={`card ${r.priority === "high" ? "high" : ""}`}>
            <header className="row wrap">
              {r.priority === "high" && <span className="chip danger">High priority</span>}
              <strong>{r.reason.replaceAll("_", " ")}</strong>
              <span className="muted">{r.target_type} · {r.open_reports_on_target} open report(s) · by @{r.reporter ?? "deleted"} · {new Date(r.created_at).toLocaleString()}</span>
            </header>
            {r.details && <p>“{r.details}”</p>}
            <TargetPreview type={r.target_type} t={r.target} />
            {r.status === "open" && (
              <div className="row wrap">
                <AdminAction path={`/admin/reports/${r.id}/resolve`} label="Dismiss" body={{ outcome: "dismiss" }} fields={[{ name: "note", label: "Note (optional)" }]} />
                <AdminAction path={`/admin/reports/${r.id}/resolve`} label={r.target_type === "user" ? "Restrict 7 days" : "Remove content"} variant="danger"
                  body={{ outcome: "remove_content" }} fields={[{ name: "note", label: "Reason shown to the creator", type: "textarea", required: true }]} />
                <AdminAction path={`/admin/reports/${r.id}/resolve`} label="Restrict account" body={{ outcome: "restrict_user" }}
                  fields={[{ name: "note", label: "Reason", required: true }, { name: "restrict_days", label: "Days", type: "number", defaultValue: "7", required: true }]} />
                <AdminAction path={`/admin/reports/${r.id}/resolve`} label="Suspend account" variant="danger" body={{ outcome: "suspend_user" }}
                  confirm="Suspend this account? They will be logged out everywhere." fields={[{ name: "note", label: "Reason", required: true }]} />
              </div>
            )}
          </article>
        ))}
        {!res.data.length && <p className="empty">No {status} reports.</p>}
      </div>
    </div>
  );
}

function TargetPreview({ type, t }: { type: string; t: Target | null }) {
  if (!t) return <p className="muted">Target no longer exists.</p>;
  if (type === "video") return (
    <div className="row">
      {/* eslint-disable-next-line @next/next/no-img-element */}
      {t.playback?.thumbnail_url && <img className="thumb" src={t.playback.thumbnail_url} alt="" />}
      <div><Link href={`/v/${t.id}`} target="_blank">Open video ↗</Link> by @{t.creator?.username}<p>{t.caption}</p></div>
    </div>
  );
  if (type === "comment") return <blockquote>@{t.author?.username}: {t.body ?? <em>(hidden)</em>}</blockquote>;
  return <p><Link href={`/u/${t.username}`} target="_blank">@{t.username} ↗</Link> · status {t.status}</p>;
}
