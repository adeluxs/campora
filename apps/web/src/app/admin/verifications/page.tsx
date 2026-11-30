import Link from "next/link";
import { api } from "@/lib/api";

type Row = { id: string; status: string; method: string; user: { username: string; name: string }; university: { short_name: string } | null; documents: number; submitted_at: string | null };
const STATUSES = ["pending_review", "needs_resubmission", "approved", "rejected", "expired"];

export const metadata = { title: "Verifications" };

export default async function VerificationQueue({ searchParams }: { searchParams: Promise<{ status?: string; page?: string }> }) {
  const sp = await searchParams;
  const status = STATUSES.includes(sp.status ?? "") ? sp.status! : "pending_review";
  const res = await api<Row[]>(`/admin/verifications?status=${status}&page=${Number(sp.page) || 1}`);
  return (
    <div className="stack-lg">
      <h1>Student verifications</h1>
      <nav className="pill-row">{STATUSES.map((s) => <Link key={s} href={`?status=${s}`} className={s === status ? "pill active" : "pill"}>{s.replace("_", " ")}</Link>)}</nav>
      <table className="table">
        <thead><tr><th>Student</th><th>Campus</th><th>Method</th><th>Evidence</th><th>Submitted</th><th /></tr></thead>
        <tbody>
          {res.data.map((v) => (
            <tr key={v.id}>
              <td>@{v.user?.username}<br /><span className="muted small">{v.user?.name}</span></td>
              <td>{v.university?.short_name}</td>
              <td>{v.method.replace("_", " ")}</td>
              <td>{v.documents} file(s)</td>
              <td className="muted">{v.submitted_at ? new Date(v.submitted_at).toLocaleString() : "—"}</td>
              <td><Link className="btn" href={`/admin/verifications/${v.id}`}>Review</Link></td>
            </tr>
          ))}
        </tbody>
      </table>
      {!res.data.length && <p className="empty">Queue is clear.</p>}
      <Pager meta={res.meta} />
    </div>
  );
}

function Pager({ meta }: { meta?: Record<string, unknown> }) {
  const page = Number(meta?.page ?? 1);
  const total = Number(meta?.total ?? 0);
  return total > 30 ? <p className="pill-row">{page > 1 && <Link className="btn" href={`?page=${page - 1}`}>Previous</Link>}{page * 30 < total && <Link className="btn" href={`?page=${page + 1}`}>Next</Link>}</p> : null;
}
