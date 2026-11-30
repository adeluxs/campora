import Link from "next/link";
import { AdminAction } from "@/components/admin/AdminAction";
import { api } from "@/lib/api";
import { eventDate } from "@/lib/format";

type Ev = { id: string; title: string; description: string | null; category: string; venue: string | null; starts_at: string; status: string; university: { short_name: string } | null; organizer?: { username: string } };

export const metadata = { title: "Events" };

export default async function Events({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  const status = ["pending", "approved", "rejected"].includes((await searchParams).status ?? "") ? (await searchParams).status! : "pending";
  const res = await api<Ev[]>(`/admin/events?status=${status}`);
  return (
    <div className="stack-lg">
      <h1>Campus Radar events</h1>
      <nav className="pill-row">{["pending", "approved", "rejected"].map((s) => <Link key={s} href={`?status=${s}`} className={s === status ? "pill active" : "pill"}>{s}</Link>)}</nav>
      <div className="queue">
        {res.data.map((e) => (
          <article key={e.id} className="card">
            <strong>{e.title}</strong>
            <span className="muted">{eventDate(e.starts_at)} · {e.category.replace("_", " ")} · {[e.venue, e.university?.short_name].filter(Boolean).join(" · ")} · by @{e.organizer?.username}</span>
            {e.description && <p>{e.description}</p>}
            {status === "pending" && (
              <div className="row wrap">
                <AdminAction path={`/admin/events/${e.id}/decision`} label="Approve" variant="primary" body={{ decision: "approved" }} />
                <AdminAction path={`/admin/events/${e.id}/decision`} label="Reject" variant="danger" body={{ decision: "rejected" }} fields={[{ name: "note", label: "Note to organiser", required: true }]} />
              </div>
            )}
          </article>
        ))}
        {!res.data.length && <p className="empty">No {status} events.</p>}
      </div>
    </div>
  );
}
