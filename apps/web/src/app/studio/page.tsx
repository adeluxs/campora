import { redirect } from "next/navigation";
import { VideoGrid } from "@/components/VideoGrid";
import { api, currentUser } from "@/lib/api";
import { compact } from "@/lib/format";
import type { Video } from "@/lib/types";

export const metadata = { title: "Creator studio" };

type Studio = {
  period_days: number;
  totals: Record<string, number>;
  daily_views: { day: string; plays: number }[];
  top_videos: Video[];
};

export default async function StudioPage({ searchParams }: { searchParams: Promise<{ days?: string }> }) {
  const me = await currentUser();
  if (!me) redirect("/login?next=/studio");
  const days = ["7", "28", "90"].includes((await searchParams).days ?? "") ? (await searchParams).days : "28";
  const s = (await api<Studio>(`/me/studio?days=${days}`)).data;
  const t = s.totals;
  const max = Math.max(1, ...s.daily_views.map((d) => d.plays));
  return (
    <div className="page">
      <header className="page-head">
        <p className="eyebrow">Creator studio</p>
        <h1>Last {s.period_days} days</h1>
        <nav className="pill-row">{["7", "28", "90"].map((d) => <a key={d} className={d === days ? "pill active" : "pill"} href={`?days=${d}`}>{d} days</a>)}</nav>
      </header>
      <dl className="kpis">
        {[["Views", t.views], ["Unique viewers", t.unique_viewers], ["New followers", t.new_followers], ["Likes", t.likes],
          ["Comments", t.comments], ["Shares", t.shares]].map(([k, v]) => <div key={k}><dt>{k}</dt><dd>{compact(Number(v))}</dd></div>)}
        <div><dt>Engagement rate</dt><dd>{t.engagement_rate}%</dd></div>
        <div><dt>Completion rate</dt><dd>{t.completion_rate}%</dd></div>
      </dl>
      <section>
        <h2>Daily views</h2>
        {s.daily_views.length ? (
          <div className="bars" role="img" aria-label="Daily views chart">
            {s.daily_views.map((d) => <span key={d.day} style={{ height: `${(d.plays / max) * 100}%` }} title={`${d.day}: ${d.plays}`} />)}
          </div>
        ) : <p className="empty">No views in this period yet.</p>}
      </section>
      <section><h2>Best-performing videos</h2><VideoGrid videos={s.top_videos} /></section>
      <p className="muted small">Earnings and payouts arrive with brand campaigns.</p>
    </div>
  );
}
