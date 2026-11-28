import Link from "next/link";
import { notFound } from "next/navigation";
import { Avatar } from "@/components/Avatar";
import { apiOrNull } from "@/lib/api";
import { timeLeft } from "@/lib/format";
import type { Challenge, UserSummary, Video } from "@/lib/types";

type Data = {
  challenge: Challenge;
  leaderboard: { formula: string; entries: { position: number; score: number; creator: UserSummary; video: Video }[] };
  universities: { short_name: string; slug: string; entries: number; likes: number }[];
};

export async function generateMetadata({ params }: { params: Promise<{ slug: string }> }) {
  const r = await apiOrNull<Data>(`/challenges/${(await params).slug}`);
  return r ? { title: r.data.challenge.title, description: r.data.challenge.description } : {};
}

export default async function ChallengePage({ params }: { params: Promise<{ slug: string }> }) {
  const res = await apiOrNull<Data>(`/challenges/${(await params).slug}`);
  if (!res) notFound();
  const { challenge: c, leaderboard, universities } = res.data;
  return (
    <div className="page">
      <header className="page-head">
        <p className="eyebrow">{c.type.replace("_", " ")} challenge · {c.is_open ? timeLeft(c.ends_at) : c.status}</p>
        <h1>{c.title}</h1>
        <p>{c.description}</p>
        <p className="muted">Post with <Link href={`/tag/${c.hashtag}`}>#{c.hashtag}</Link>{c.students_only ? " · verified students only" : ""}{c.sponsor_name ? ` · sponsored by ${c.sponsor_name}` : ""}</p>
        {c.prize_description && <p className="chip uni">🏆 {c.prize_description}</p>}
      </header>
      {c.rules && <section><h2>Rules</h2><p className="pre">{c.rules}</p></section>}
      {universities.length > 0 && (
        <section>
          <h2>Campus standings</h2>
          <ol className="standings">{universities.map((u) => <li key={u.slug}><Link href={`/campus/${u.slug}`}>{u.short_name}</Link><span className="muted">{u.entries} entries · {u.likes} likes</span></li>)}</ol>
        </section>
      )}
      <section>
        <h2>Leaderboard</h2>
        <p className="muted small">Scored transparently: {leaderboard.formula}</p>
        {leaderboard.entries.length ? (
          <ol className="leaderboard">
            {leaderboard.entries.map((e) => (
              <li key={e.video.id}>
                <span className="pos">{e.position}</span>
                <Avatar user={e.creator} size={36} />
                <Link href={`/v/${e.video.id}`}>@{e.creator.username}</Link>
                <span className="score">{e.score.toFixed(1)}</span>
              </li>
            ))}
          </ol>
        ) : <p className="empty">No entries yet.</p>}
      </section>
    </div>
  );
}
