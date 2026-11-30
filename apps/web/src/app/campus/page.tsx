import Link from "next/link";
import { api } from "@/lib/api";
import type { University } from "@/lib/types";

export const metadata = { title: "Campuses" };

export default async function CampusIndex({ searchParams }: { searchParams: Promise<{ q?: string }> }) {
  const { q } = await searchParams;
  const res = await api<University[]>(`/universities${q ? `?q=${encodeURIComponent(q)}` : ""}`, { revalidate: 300 }).catch(() => null);
  return (
    <div className="page">
      <header className="page-head">
        <p className="eyebrow">Campus</p>
        <h1>Pick your campus</h1>
        <p className="muted">See what&apos;s trending, who&apos;s creating and what&apos;s happening this week.</p>
      </header>
      <form className="searchbar" role="search">
        <input name="q" defaultValue={q} placeholder="Search universities and polytechnics" aria-label="Search campuses" />
      </form>
      <div className="campus-list">
        {(res?.data ?? []).map((u) => (
          <Link key={u.id} href={`/campus/${u.slug}`} className="campus-card">
            <span className="campus-mark" aria-hidden="true">{u.short_name.slice(0, 8)}</span>
            <span><strong>{u.name}</strong><span className="muted">{[u.city, u.state].filter(Boolean).join(", ")}</span></span>
          </Link>
        ))}
      </div>
    </div>
  );
}
