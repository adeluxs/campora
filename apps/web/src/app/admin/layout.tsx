import Link from "next/link";
import { notFound } from "next/navigation";
import { currentUser } from "@/lib/api";

export const metadata = { title: { default: "Admin", template: "%s · Campora Admin" }, robots: { index: false } };
export const dynamic = "force-dynamic";

const SECTIONS = [
  { href: "/admin", label: "Overview", perm: "admin.access" },
  { href: "/admin/verifications", label: "Verifications", perm: "verifications.review" },
  { href: "/admin/reports", label: "Reports", perm: "reports.manage" },
  { href: "/admin/videos", label: "Flagged videos", perm: "videos.moderate" },
  { href: "/admin/appeals", label: "Appeals", perm: "appeals.review" },
  { href: "/admin/users", label: "Users", perm: "users.manage" },
  { href: "/admin/universities", label: "Universities", perm: "universities.manage" },
  { href: "/admin/events", label: "Events", perm: "events.manage" },
  { href: "/admin/challenges", label: "Challenges", perm: "challenges.manage" },
  { href: "/admin/audit", label: "Audit log", perm: "audit.view" },
];

export default async function AdminLayout({ children }: { children: React.ReactNode }) {
  const me = await currentUser();
  // The API enforces every permission; hiding the area here is only a convenience.
  if (!me || !me.permissions.includes("admin.access")) notFound();
  return (
    <div className="admin">
      <nav className="admin-nav" aria-label="Admin sections">
        <p className="eyebrow">Admin</p>
        {SECTIONS.filter((s) => me.permissions.includes(s.perm)).map((s) => <Link key={s.href} href={s.href}>{s.label}</Link>)}
        <p className="muted small">Signed in as @{me.username} · {me.roles.join(", ")}</p>
      </nav>
      <div className="admin-main">{children}</div>
    </div>
  );
}
