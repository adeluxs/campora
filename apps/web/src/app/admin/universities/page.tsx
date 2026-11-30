import { AdminAction, type Field } from "@/components/admin/AdminAction";
import { api } from "@/lib/api";

type Uni = { id: string; name: string; short_name: string; slug: string; type: string; state: string | null; city: string | null; hashtag: string | null; email_domains: string[]; is_active: boolean; stats?: { verified_students: number } };

export const metadata = { title: "Universities" };

const fields = (u?: Uni): Field[] => [
  { name: "name", label: "Full name", required: !u, defaultValue: u?.name },
  { name: "short_name", label: "Short name", required: !u, defaultValue: u?.short_name },
  { name: "type", label: "Type", type: "select", required: true, defaultValue: u?.type ?? "university",
    options: ["university", "polytechnic", "college_of_education", "other"].map((t) => ({ value: t, label: t.replaceAll("_", " ") })) },
  { name: "state", label: "State", defaultValue: u?.state ?? "" },
  { name: "city", label: "City", defaultValue: u?.city ?? "" },
  { name: "hashtag", label: "Campus hashtag", defaultValue: u?.hashtag ?? "" },
  { name: "email_domains", label: "Student-only email domains (comma separated)", defaultValue: u?.email_domains.join(", "), placeholder: "e.g. live.example.edu.ng — never the staff domain" },
  { name: "is_active", label: "Active (visible and accepting verifications)", type: "checkbox", defaultValue: String(u?.is_active ?? true) },
];

export default async function Universities() {
  const res = await api<Uni[]>("/admin/universities");
  return (
    <div className="stack-lg">
      <h1>Universities</h1>
      <div className="callout">
        <strong>Student email domains.</strong> Only add a domain after confirming with the institution (or several current students) that
        <em> only students</em> receive addresses on it. A school&apos;s main domain usually covers staff too — anyone with such an address would
        be auto-verified as a student. When in doubt, leave it empty and rely on ID-card review.
      </div>
      <AdminAction path="/admin/universities" label="Add university" variant="primary" fields={fields()} transform="csv-domains" />
      <table className="table">
        <thead><tr><th>Institution</th><th>Location</th><th>Student domains</th><th>Verified students</th><th /></tr></thead>
        <tbody>
          {res.data.map((u) => (
            <tr key={u.id} className={u.is_active ? "" : "muted"}>
              <td><strong>{u.short_name}</strong> · {u.name}<br /><span className="small muted">/{u.slug} · {u.type}{u.is_active ? "" : " · inactive"}</span></td>
              <td>{[u.city, u.state].filter(Boolean).join(", ")}</td>
              <td className="small">{u.email_domains.length ? u.email_domains.join(", ") : <span className="muted">none — ID review only</span>}</td>
              <td>{u.stats?.verified_students ?? 0}</td>
              <td><AdminAction path={`/admin/universities/${u.slug}`} method="PATCH" label="Edit" fields={fields(u)} transform="csv-domains" /></td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
