import Link from "next/link";
import { AdminAction } from "@/components/admin/AdminAction";
import { api } from "@/lib/api";
import type { Video } from "@/lib/types";

export const metadata = { title: "Flagged videos" };

export default async function FlaggedVideos() {
  const res = await api<(Video & { status?: string; moderation_status?: string })[]>("/admin/videos?moderation_status=flagged");
  return (
    <div className="stack-lg">
      <h1>Flagged videos</h1>
      <p className="muted">Held back by automated checks or high-risk reports. Approving publishes the video if the creator asked to publish.</p>
      <div className="queue">
        {res.data.map((v) => (
          <article key={v.id} className="card row">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            {v.playback.thumbnail_url && <img className="thumb" src={v.playback.thumbnail_url} alt="" />}
            <div className="grow">
              <strong>@{v.creator.username}</strong> <span className="muted">· {v.status}</span>
              <p>{v.caption}</p>
              {v.playback.hls_url && <Link href={`/v/${v.id}`} target="_blank">Watch ↗</Link>}
              <div className="row wrap">
                <AdminAction path={`/admin/videos/${v.id}/approve`} label="Approve" variant="primary" />
                <AdminAction path={`/admin/videos/${v.id}/remove`} label="Remove" variant="danger" fields={[
                  { name: "reason", label: "Reason shown to the creator", type: "textarea", required: true },
                  { name: "policy", label: "Policy", type: "select", options: ["harassment", "bullying", "non_consensual_recording", "private_information", "copyright", "sexual_content", "violence", "hate", "spam", "other"].map((p) => ({ value: p, label: p.replaceAll("_", " ") })) },
                ]} />
              </div>
            </div>
          </article>
        ))}
        {!res.data.length && <p className="empty">Nothing flagged.</p>}
      </div>
    </div>
  );
}
