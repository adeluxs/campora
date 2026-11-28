import { notFound } from "next/navigation";
import { AdminAction } from "@/components/admin/AdminAction";
import { apiOrNull } from "@/lib/api";

type Case = {
  id: string; status: string; method: string; student_status: string; institutional_email: string | null;
  expected_graduation_year: number | null; has_matric_number: boolean;
  user: { username: string; name: string; joined_at: string }; university: { name: string };
  documents: { id: string; kind: string; mime_type: string; size_bytes: number; url: string; url_expires_in_seconds: number }[];
  history: { from: string | null; to: string; note: string | null; actor: string | null; at: string }[];
  decision_reason: string | null;
};

export const metadata = { title: "Review verification" };

/** Evidence links are short-lived signed URLs; they are opened through the same-origin proxy so the session token is attached. */
const viaProxy = (url: string) => url.replace(/^\/api\/v1/, "/api/proxy");

export default async function VerificationCase({ params }: { params: Promise<{ id: string }> }) {
  const res = await apiOrNull<Case>(`/admin/verifications/${(await params).id}`);
  if (!res) notFound();
  const v = res.data;
  return (
    <div className="stack-lg">
      <header>
        <p className="eyebrow">{v.status.replace("_", " ")}</p>
        <h1>@{v.user.username} → {v.university.name}</h1>
        <p className="muted">{v.user.name} · joined {new Date(v.user.joined_at).toLocaleDateString()} · {v.method.replace("_", " ")} · {v.student_status}
          {v.expected_graduation_year ? ` · graduating ${v.expected_graduation_year}` : ""}{v.has_matric_number ? " · matric number provided (stored hashed)" : ""}</p>
        {v.institutional_email && <p>Institutional email: <strong>{v.institutional_email}</strong></p>}
      </header>

      <section>
        <h2>Evidence</h2>
        <p className="muted small">Links expire after {Math.round((v.documents[0]?.url_expires_in_seconds ?? 300) / 60)} minutes and every view is recorded in the audit log. Do not download or share these files.</p>
        <div className="evidence">
          {v.documents.map((d) => d.mime_type.startsWith("image/") ? (
            // eslint-disable-next-line @next/next/no-img-element
            <a key={d.id} href={viaProxy(d.url)} target="_blank" rel="noopener noreferrer"><img src={viaProxy(d.url)} alt={`Evidence: ${d.kind}`} /></a>
          ) : (
            <a key={d.id} className="btn" href={viaProxy(d.url)} target="_blank" rel="noopener noreferrer">Open {d.kind.replaceAll("_", " ")} ({Math.round(d.size_bytes / 1024)} KB)</a>
          ))}
          {!v.documents.length && <p className="muted">No documents (email verification or already purged).</p>}
        </div>
      </section>

      {v.status === "pending_review" && (
        <section className="row wrap">
          <AdminAction path={`/admin/verifications/${v.id}/decision`} label="Approve" variant="primary" body={{ decision: "approved" }} confirm="Approve this student?" />
          <AdminAction path={`/admin/verifications/${v.id}/decision`} label="Ask for new evidence" body={{ decision: "needs_resubmission" }}
            fields={[{ name: "reason", label: "What should they fix?", type: "textarea", required: true, placeholder: "e.g. The photo is blurry — please retake it in good light." }]} />
          <AdminAction path={`/admin/verifications/${v.id}/decision`} label="Reject" variant="danger" body={{ decision: "rejected" }}
            fields={[{ name: "reason", label: "Reason shown to the student", type: "textarea", required: true }]} />
        </section>
      )}

      <section>
        <h2>History</h2>
        <table className="table"><tbody>
          {v.history.map((h, i) => <tr key={i}><td>{h.from ? `${h.from} → ` : ""}{h.to}</td><td>{h.note}</td><td>@{h.actor ?? "system"}</td><td className="muted">{new Date(h.at).toLocaleString()}</td></tr>)}
        </tbody></table>
      </section>
    </div>
  );
}
