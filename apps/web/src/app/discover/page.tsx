import Link from "next/link";
import { Avatar, Badges } from "@/components/Avatar";
import { VideoGrid } from "@/components/VideoGrid";
import { api } from "@/lib/api";
import { timeLeft } from "@/lib/format";
import { EventList } from "@/components/EventList";
import type { CampusEvent, Challenge, University as UniversityResult, UserSummary, Video } from "@/lib/types";

export const metadata = { title: "Discover" };
export const dynamic = "force-dynamic";

type DiscoverData = {
  trending: Video[];
  on_your_campus: Video[];
  trending_hashtags: { tag: string; recent_videos: number }[];
  new_creators: UserSummary[];
  popular_creators: UserSummary[];
  challenges: Challenge[];
  events: CampusEvent[];
  categories: { id: number; slug: string; name: string }[];
};
type SearchData = { users?: UserSummary[]; videos?: Video[]; hashtags?: { tag: string; videos_count: number }[]; universities?: UniversityResult[]; events?: CampusEvent[] };

export default async function DiscoverPage({ searchParams }: { searchParams: Promise<{ q?: string }> }) {
  const { q } = await searchParams;
  const query = q?.trim() ?? "";

  return (
    <div className="page">
      <form className="searchbar" action="/discover" role="search">
        <input name="q" defaultValue={query} placeholder="Search creators, campuses, hashtags, videos" aria-label="Search" minLength={2} />
        <button className="btn primary">Search</button>
      </form>
      {query.length >= 2 ? <Results q={query} /> : <Explore />}
    </div>
  );
}

async function Results({ q }: { q: string }) {
  const res = await api<SearchData>(`/search?q=${encodeURIComponent(q)}`).catch(() => null);
  const d = res?.data ?? {};
  const nothing = !d.users?.length && !d.videos?.length && !d.hashtags?.length && !d.universities?.length && !d.events?.length;
  if (nothing) return <p className="empty">No results for “{q}”.</p>;
  return (
    <>
      {!!d.users?.length && <section><h2>Creators</h2><CreatorRow users={d.users} /></section>}
      {!!d.universities?.length && (
        <section><h2>Campuses</h2><div className="pill-row">{d.universities.map((u) => <Link key={u.id} className="pill" href={`/campus/${u.slug}`}>🎓 {u.name}</Link>)}</div></section>
      )}
      {!!d.hashtags?.length && (
        <section><h2>Hashtags</h2><div className="pill-row">{d.hashtags.map((h) => <Link key={h.tag} className="pill" href={`/tag/${h.tag}`}>#{h.tag}</Link>)}</div></section>
      )}
      {!!d.videos?.length && <section><h2>Videos</h2><VideoGrid videos={d.videos} /></section>}
      {!!d.events?.length && <section><h2>Events</h2><EventList events={d.events} /></section>}
    </>
  );
}

async function Explore() {
  const res = await api<DiscoverData>("/discover").catch(() => null);
  if (!res) return <p className="empty">Discover is unavailable right now.</p>;
  const d = res.data;
  return (
    <>
      <section>
        <h2>Trending now</h2>
        <VideoGrid videos={d.trending} />
      </section>
      {d.on_your_campus.length > 0 && (
        <section><h2>Popular on your campus</h2><VideoGrid videos={d.on_your_campus} /></section>
      )}
      {d.trending_hashtags.length > 0 && (
        <section>
          <h2>Trending hashtags</h2>
          <div className="pill-row">{d.trending_hashtags.map((h) => <Link key={h.tag} className="pill" href={`/tag/${h.tag}`}>#{h.tag}</Link>)}</div>
        </section>
      )}
      {d.challenges.length > 0 && (
        <section>
          <h2>Trending challenges</h2>
          <div className="cards">
            {d.challenges.map((c) => (
              <Link key={c.id} href={`/challenges/${c.slug}`} className="card challenge">
                <span className="eyebrow">{c.type.replace("_", " ")} · {timeLeft(c.ends_at)}</span>
                <strong>{c.title}</strong>
                <span className="muted">#{c.hashtag} · {c.entries_count ?? 0} entries</span>
              </Link>
            ))}
          </div>
        </section>
      )}
      <section><h2>New creators</h2><CreatorRow users={d.new_creators} /></section>
      <section>
        <h2>Popular categories</h2>
        <div className="pill-row">{d.categories.map((c) => <Link key={c.slug} className="pill" href={`/discover?q=${encodeURIComponent(c.name.split(" ")[0])}`}>{c.name}</Link>)}</div>
      </section>
      {d.events.length > 0 && <section><h2>Upcoming events</h2><EventList events={d.events} /></section>}
    </>
  );
}

function CreatorRow({ users }: { users: UserSummary[] }) {
  if (!users.length) return <p className="empty">No creators yet.</p>;
  return (
    <div className="creator-row">
      {users.map((u) => (
        <Link key={u.id} href={`/u/${u.username}`} className="creator-card">
          <Avatar user={u} size={56} />
          <strong>@{u.username}</strong>
          <span className="badges"><Badges user={u} /></span>
        </Link>
      ))}
    </div>
  );
}
