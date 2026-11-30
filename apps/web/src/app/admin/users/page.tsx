import Link from "next/link";
import { AdminAction } from "@/components/admin/AdminAction";
import { api, currentUser } from "@/lib/api";

type Row = { id: string; username: string; name: string; email: string | null; account_type: string; status: string; is_verified_student: boolean; university: string | null; roles: string[]; videos: number; followers: number; created_at: string; last_seen_at: string | null };
const ROLES = ["super_admin", "admin", "moderator", "verification_reviewer", "campus_ambassador"];

export const metadata = { title: "Users" };

export default async function Users({ searchParams }: { searchParams: Promise<{ q?: string; status?: string; page?: string }> }) {
  const sp = await searchParams;
  const me = await currentUser();
  const qs = new URLSearchParams({ ...(sp.q ? { q: sp.q } : {}), ...(sp.status ? { status: sp.status } : {}), page: String(Number(sp.page) || 1) });
  const res = await api<Row[]>(`/admin/users?${qs}`);
  const canRoles = me?.permissions.includes("roles.manage");
  return (
    <div className="stack-lg">
      <h1>Users</h1>
      <form className="row wrap">
        <input name="q" defaultValue={sp.q} placeholder="Username, name or email" />
        <select name="status" defaultValue={sp.status ?? ""}><option value="">Any status</option><option>active</option><option>restricted</option><option>suspended</option></select>
        <button className="btn">Search</button>
      </form>
      <table className="table">
        <thead><tr><th>User</th><th>Type</th><th>Status</th><th>Roles</th><th>Activity</th><th>Actions</th></tr></thead>
        <tbody>
          {res.data.map((u) => (
            <tr key={u.id}>
              <td><Link href={`/u/${u.username}`} target="_blank">@{u.username}</Link><br /><span className="muted small">{u.name} · {u.email}</span></td>
              <td>{u.account_type}{u.is_verified_student ? ` · 🎓 ${u.university}` : ""}</td>
              <td><span className={`chip ${u.status !== "active" ? "danger" : ""}`}>{u.status}</span></td>
              <td className="small">{u.roles.join(", ") || "—"}</td>
              <td className="small muted">{u.videos} videos · {u.followers} followers<br />seen {u.last_seen_at ? new Date(u.last_seen_at).toLocaleDateString() : "never"}</td>
              <td className="actions-cell">
                {u.status === "active" ? (
                  <>
                    <AdminAction path={`/admin/users/${u.id}/restrict`} label="Restrict" fields={[{ name: "reason", label: "Reason", required: true }, { name: "days", label: "Days", type: "number", defaultValue: "7", required: true }]} />
                    <AdminAction path={`/admin/users/${u.id}/suspend`} label="Suspend" variant="danger" confirm={`Suspend @${u.username}?`} fields={[{ name: "reason", label: "Reason", required: true }]} />
                  </>
                ) : (
                  <AdminAction path={`/admin/users/${u.id}/restore`} label="Restore" variant="primary" fields={[{ name: "reason", label: "Reason" }]} />
                )}
                <AdminAction path={`/admin/users/${u.id}/creator-verification`} label="Verify creator" body={{ verified: true }} />
                {canRoles && (
                  <RoleForm id={u.id} current={u.roles} />
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      <p className="pill-row">
        {Number(res.meta?.page) > 1 && <Link className="btn" href={`?${new URLSearchParams({ ...Object.fromEntries(qs), page: String(Number(res.meta?.page) - 1) })}`}>Previous</Link>}
        {Number(res.meta?.page) * 30 < Number(res.meta?.total) && <Link className="btn" href={`?${new URLSearchParams({ ...Object.fromEntries(qs), page: String(Number(res.meta?.page) + 1) })}`}>Next</Link>}
      </p>
    </div>
  );
}

function RoleForm({ id, current }: { id: string; current: string[] }) {
  return (
    <AdminAction path={`/admin/users/${id}/roles`} method="PUT" label="Set role" transform="role"
      fields={[{ name: "role", label: "Role (replaces existing)", type: "select", options: [{ value: "none", label: "No staff role" }, ...ROLES.map((r) => ({ value: r, label: r.replaceAll("_", " ") }))], defaultValue: current[0] ?? "none", required: true }]}
    />
  );
}
