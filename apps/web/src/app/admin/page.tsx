import Link from "next/link";
import { api } from "@/lib/api";

type Overview = {
  users: Record<string, number>;
  content: Record<string, number>;
  queues: Record<string, number>;
  safety: { reports_per_1000_videos: number };
  recent_activity: { action: string; actor: string | null; at: string }[];
};

const LABEL: Record<string, string> = {
  total: "Users", new_24h: "New (24h)", daily_active: "Daily active", weekly_active: "Weekly active", verified_students: "Verified students",
  restricted: "Restricted / suspended", published_videos: "Published videos", uploads_24h: "Uploads (24h)", active_creators_7d: "Active creators (7d)",
  views_24h: "Views (24h)", processing_failures_24h: "Processing failures (24h)", pending_verifications: "Pending verifications",
  open_reports: "Open reports", high_priority_reports: "High-priority reports", flagged_videos: "Flagged videos", open_appeals: "Open appeals",
  pending_events: "Pending events",
};
const QUEUE_LINK: Record<string, string> = {
  pending_verifications: "/admin/verifications", open_reports: "/admin/reports", high_priority_reports: "/admin/reports",
  flagged_videos: "/admin/videos", open_appeals: "/admin/appeals", pending_events: "/admin/events",
};

export default async function AdminOverview() {
  const d = (await api<Overview>("/admin/overview")).data;
  return (
    <div className="stack-lg">
      <h1>Overview</h1>
      <section><h2>Queues</h2><Kpis data={d.queues} links /></section>
      <section><h2>People</h2><Kpis data={d.users} /></section>
      <section><h2>Content</h2><Kpis data={{ ...d.content, reports_per_1000_videos: d.safety.reports_per_1000_videos }} /></section>
      <section>
        <h2>Recent staff activity</h2>
        <table className="table"><tbody>
          {d.recent_activity.map((a, i) => <tr key={i}><td>{a.action}</td><td>@{a.actor ?? "system"}</td><td className="muted">{new Date(a.at).toLocaleString()}</td></tr>)}
        </tbody></table>
      </section>
    </div>
  );
}

function Kpis({ data, links }: { data: Record<string, number>; links?: boolean }) {
  return (
    <dl className="kpis">
      {Object.entries(data).map(([k, v]) => {
        const inner = <><dt>{LABEL[k] ?? k.replaceAll("_", " ")}</dt><dd>{v}</dd></>;
        return links && QUEUE_LINK[k] ? <Link key={k} href={QUEUE_LINK[k]} className={v > 0 ? "kpi-alert" : ""}>{inner}</Link> : <div key={k}>{inner}</div>;
      })}
    </dl>
  );
}
