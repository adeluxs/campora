import Link from "next/link";
import type { Video } from "@/lib/types";
import { compact } from "@/lib/format";

export function VideoGrid({ videos, empty = "No videos yet." }: { videos: Video[]; empty?: string }) {
  if (!videos.length) return <p className="empty">{empty}</p>;
  return (
    <div className="grid">
      {videos.map((v) => (
        <Link key={v.id} href={`/v/${v.id}`} className="tile" aria-label={v.caption ?? "Video"}>
          {v.playback.thumbnail_url ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img src={v.playback.thumbnail_url} alt="" loading="lazy" />
          ) : (
            <span className="tile-fallback" />
          )}
          <span className="tile-meta">▶ {compact(v.stats.views)}</span>
          {v.is_sponsored && <span className="sponsored">Sponsored</span>}
        </Link>
      ))}
    </div>
  );
}
