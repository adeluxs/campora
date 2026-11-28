import Link from "next/link";
import { notFound } from "next/navigation";
import { Avatar, Badges } from "@/components/Avatar";
import { EventList } from "@/components/EventList";
import { VideoGrid } from "@/components/VideoGrid";
import { apiOrNull } from "@/lib/api";
import { compact, timeLeft } from "@/lib/format";
import type { CampusEvent, Challenge, University, UserSummary, Video } from "@/lib/types";

type CampusData = {
  university: University;
  trending: Video[];
  creators: UserSummary[];
  events: CampusEvent[];
  challenges: Challenge[];
  viewer: { is_member: boolean } | null;
};

export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }) {
  const res = await apiOrNull<CampusData>(`/universities/${(await params).slug}`);
  return res ? { title: res.data.university.name, description: `What's happening at ${res.data.university.name} on Campora.` } : {};
}

export default async function CampusPage({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = await params;
  const [page, feed] = await Promise.all([
    apiOrNull<CampusData>(`/universities/${slug}`),
    apiOrNull<Video[]>(`/universities/${slug}/feed`),
  ]);
  if (!page) notFound();
  const { university: u, trending, creators, events, challenges, viewer } = page.data;

  return (
    <div className="page">
      <header className="campus-hero">
        <span className="campus-mark big" aria-hidden="true">{u.short_name.slice(0, 8)}</span>
        <div>
          <p className="eyebrow">{u.type.replaceAll("_", " ")} · {u.city ?? u.state}</p>
          <h1>{u.name}</h1>
          <p className="muted">
            {compact(u.stats?.verified_students ?? 0)} verified students · {compact(u.stats?.videos ?? 0)} videos
            {u.hashtag && <> · <Link href={`/tag/${u.hashtag}`}>#{u.hashtag}</Link></>}
          </p>
        </div>
        {viewer && !viewer.is_member && <Link href="/verify" className="btn">I study here</Link>}
        {viewer?.is_member && <span className="chip uni">You&apos;re a verified student here</span>}
      </header>

      <section><h2>Campus spotlight</h2><VideoGrid videos={trending} empty="No trending videos yet — be the first to post." /></section>
      {creators.length > 0 && (
        <section>
          <h2>Student creators</h2>
          <div className="creator-row">
            {creators.map((c) => (
              <Link key={c.id} href={`/u/${c.username}`} className="creator-card"><Avatar user={c} size={56} /><strong>@{c.username}</strong><span className="badges"><Badges user={c} /></span></Link>
            ))}
          </div>
        </section>
      )}
      {challenges.length > 0 && (
        <section>
          <h2>Campus battles & challenges</h2>
          <div className="cards">
            {challenges.map((c) => (
              <Link key={c.id} href={`/challenges/${c.slug}`} className="card challenge">
                <span className="eyebrow">{timeLeft(c.ends_at)}</span><strong>{c.title}</strong><span className="muted">#{c.hashtag}</span>
              </Link>
            ))}
          </div>
        </section>
      )}
      <section><h2>Events</h2>{events.length ? <EventList events={events} /> : <p className="empty">No upcoming events. <Link href="/events">Submit one</Link>.</p>}</section>
      <section><h2>Latest from campus</h2><VideoGrid videos={feed?.data ?? []} /></section>
    </div>
  );
}
