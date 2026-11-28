import Link from "next/link";
import { AdminAction, type Field } from "@/components/admin/AdminAction";
import { api } from "@/lib/api";
import type { Challenge } from "@/lib/types";

export const metadata = { title: "Challenges" };

const TYPES = ["comedy", "dance", "fashion", "talent", "educational", "sports", "photography", "inter_university"];
const STATUSES = ["draft", "active", "judging", "completed", "cancelled"];

const createFields: Field[] = [
  { name: "title", label: "Title", required: true },
  { name: "description", label: "Description", type: "textarea", required: true },
  { name: "rules", label: "Rules", type: "textarea" },
  { name: "type", label: "Type", type: "select", required: true, options: TYPES.map((t) => ({ value: t, label: t.replace("_", " ") })) },
  { name: "hashtag", label: "Hashtag", required: true, placeholder: "#ComedyCup" },
  { name: "starts_at", label: "Starts", type: "datetime-local", required: true },
  { name: "ends_at", label: "Ends", type: "datetime-local", required: true },
  { name: "sponsor_name", label: "Sponsor" },
  { name: "prize_description", label: "Prize" },
  { name: "winner_selection", label: "Winner selection", type: "select", required: true, options: [{ value: "weighted_score", label: "Published weighted score" }, { value: "jury", label: "Jury" }] },
  { name: "students_only", label: "Verified students only", type: "checkbox", defaultValue: "true" },
  { name: "status", label: "Status", type: "select", required: true, defaultValue: "draft", options: STATUSES.map((s) => ({ value: s, label: s })) },
];

export default async function Challenges() {
  const res = await api<Challenge[]>("/admin/challenges");
  return (
    <div className="stack-lg">
      <h1>Challenges</h1>
      <AdminAction path="/admin/challenges" label="New challenge" variant="primary" fields={createFields} transform="datetimes" />
      <table className="table">
        <thead><tr><th>Challenge</th><th>Window</th><th>Entries</th><th>Status</th><th /></tr></thead>
        <tbody>
          {res.data.map((c) => (
            <tr key={c.id}>
              <td><Link href={`/challenges/${c.slug}`} target="_blank">{c.title}</Link><br /><span className="small muted">#{c.hashtag} · {c.type.replace("_", " ")}</span></td>
              <td className="small">{new Date(c.starts_at).toLocaleDateString()} – {new Date(c.ends_at).toLocaleDateString()}</td>
              <td>{c.entries_count ?? 0}</td>
              <td><span className="chip">{c.status}</span></td>
              <td>
                <AdminAction path={`/admin/challenges/${c.slug}`} method="PATCH" label="Change status"
                  fields={[{ name: "status", label: "Status", type: "select", required: true, defaultValue: c.status, options: STATUSES.map((s) => ({ value: s, label: s })) }]} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      <p className="muted small">To record final standings, open the public challenge page to read the leaderboard, then use the finalize endpoint (jury results) — a results editor is planned.</p>
    </div>
  );
}
