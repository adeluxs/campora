import Link from "next/link";
import { api } from "@/lib/api";

type Log = { id: number; action: string; actor: string | null; subject_type: string | null; subject_id: string | null; metadata: Record<string, unknown> | null; ip_address: string | null; created_at: string };

export const metadata = { title: "Audit log" };

export default async function Audit({ searchParams }: { searchParams: Promise<{ action?: string; page?: string }> }) {
  const sp = await searchParams;
  const page = Number(sp.page) || 1;
  const res = await api<Log[]>(`/admin/audit-logs?page=${page}${sp.action ? `&action=${encodeURIComponent(sp.action)}` : ""}`);
  return (
    <div className="stack-lg">
      <h1>Audit log</h1>
      <form className="row wrap">
        <input name="action" defaultValue={sp.action} placeholder="Filter by action prefix, e.g. verification. or user." />
        <button className="btn">Filter</button>
      </form>
      <table className="table">
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Subject</th><th>Details</th></tr></thead>
        <tbody>
          {res.data.map((l) => (
            <tr key={l.id}>
              <td className="small muted">{new Date(l.created_at).toLocaleString()}</td>
              <td>@{l.actor ?? "system"}<br /><span className="small muted">{l.ip_address}</span></td>
              <td><code>{l.action}</code></td>
              <td className="small">{l.subject_type} {l.subject_id?.slice(0, 8)}</td>
              <td className="small"><code>{l.metadata ? JSON.stringify(l.metadata).slice(0, 160) : ""}</code></td>
            </tr>
          ))}
        </tbody>
      </table>
      <p className="pill-row">
        {page > 1 && <Link className="btn" href={`?page=${page - 1}${sp.action ? `&action=${sp.action}` : ""}`}>Newer</Link>}
        {page * 50 < Number(res.meta?.total ?? 0) && <Link className="btn" href={`?page=${page + 1}${sp.action ? `&action=${sp.action}` : ""}`}>Older</Link>}
      </p>
    </div>
  );
}
