import { eventDate } from "@/lib/format";
import type { CampusEvent } from "@/lib/types";

export function EventList({ events }: { events: CampusEvent[] }) {
  return (
    <ul className="events">
      {events.map((e) => (
        <li key={e.id}>
          <time>{eventDate(e.starts_at)}</time>
          <div><strong>{e.title}</strong><span className="muted">{[e.venue, e.university?.short_name].filter(Boolean).join(" · ")}</span></div>
          <span className="chip">{e.category.replace("_", " ")}</span>
        </li>
      ))}
    </ul>
  );
}
