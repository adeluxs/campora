import { AdminAction } from "@/components/admin/AdminAction";
import { api } from "@/lib/api";

type Appeal = { id: string; status: string; message: string; user: string | null; created_at: string; action: { action: string; reason: string | null; policy: string | null; target_type: string; target_id: string } };

export const metadata = { title: "Appeals" };

export default async function Appeals() {
  const res = await api<Appeal[]>("/admin/appeals?status=open");
  return (
    <div className="stack-lg">
      <h1>Appeals</h1>
      <p className="muted">A different moderator from the one who made the original decision must review each appeal.</p>
      <div className="queue">
        {res.data.map((a) => (
          <article key={a.id} className="card">
            <p><strong>@{a.user}</strong> appeals <strong>{a.action.action.replaceAll("_", " ")}</strong> of a {a.action.target_type}
              {a.action.policy ? ` under “${a.action.policy}”` : ""}. <span className="muted">{new Date(a.created_at).toLocaleString()}</span></p>
            <p className="muted">Original reason: {a.action.reason}</p>
            <blockquote>{a.message}</blockquote>
            <div className="row wrap">
              <AdminAction path={`/admin/appeals/${a.id}/decision`} label="Uphold decision" body={{ decision: "upheld" }} fields={[{ name: "note", label: "Note to user" }]} />
              <AdminAction path={`/admin/appeals/${a.id}/decision`} label="Overturn & restore" variant="primary" body={{ decision: "overturned" }} fields={[{ name: "note", label: "Note to user" }]} />
            </div>
          </article>
        ))}
        {!res.data.length && <p className="empty">No open appeals.</p>}
      </div>
    </div>
  );
}
