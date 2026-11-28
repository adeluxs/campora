import { EventList } from "@/components/EventList";
import { EventSubmit } from "@/components/EventSubmit";
import { api, currentUser } from "@/lib/api";
import type { CampusEvent, University } from "@/lib/types";

export const metadata = { title: "Campus Radar" };
export const dynamic = "force-dynamic";

export default async function EventsPage({ searchParams }: { searchParams: Promise<{ university?: string }> }) {
  const { university } = await searchParams;
  const [events, unis, me] = await Promise.all([
    api<CampusEvent[]>(`/events${university ? `?university=${encodeURIComponent(university)}` : ""}`).catch(() => ({ data: [] as CampusEvent[] })),
    api<University[]>("/universities").catch(() => ({ data: [] as University[] })),
    currentUser(),
  ]);
  return (
    <div className="page">
      <header className="page-head">
        <p className="eyebrow">Campus Radar</p>
        <h1>What&apos;s happening</h1>
        <p className="muted">Concerts, sports, talent shows, celebrations and student-organisation activities.</p>
      </header>
      <form className="pill-row" role="search">
        <select name="university" defaultValue={university ?? ""} aria-label="Filter by campus">
          <option value="">All campuses</option>
          {unis.data.map((u) => <option key={u.id} value={u.slug}>{u.short_name}</option>)}
        </select>
        <button className="btn">Filter</button>
      </form>
      {events.data.length ? <EventList events={events.data} /> : <p className="empty">No upcoming events yet.</p>}
      {me && <EventSubmit universities={unis.data} />}
    </div>
  );
}
