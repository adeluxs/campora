import { notFound } from "next/navigation";
import { Comments } from "@/components/Comments";
import { VideoFeed } from "@/components/VideoFeed";
import { apiOrNull, currentUser } from "@/lib/api";
import type { Comment, Video } from "@/lib/types";

export async function generateMetadata({ params }: { params: Promise<{ id: string }> }) {
  const res = await apiOrNull<Video>(`/videos/${(await params).id}`);
  if (!res) return {};
  const v = res.data;
  const title = `@${v.creator.username}${v.university ? ` · ${v.university.short_name}` : ""}`;
  return {
    title,
    description: v.caption ?? "Watch on Campora",
    openGraph: { title, description: v.caption ?? undefined, type: "video.other", images: v.playback.thumbnail_url ? [v.playback.thumbnail_url] : [] },
    twitter: { card: "summary_large_image" },
  };
}

export default async function VideoPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  const [video, comments, me] = await Promise.all([apiOrNull<Video>(`/videos/${id}`), apiOrNull<Comment[]>(`/videos/${id}/comments`), currentUser()]);
  if (!video) notFound();
  return (
    <div className="watch">
      <div className="watch-player"><VideoFeed initial={[video.data]} initialCursor={null} source="/feed/for-you" signedIn={!!me} /></div>
      <aside className="watch-side" id="comments">
        <h2>{video.data.stats.comments} comments</h2>
        <Comments videoId={id} initial={comments?.data ?? []} cursor={comments?.meta?.next_cursor ?? null} signedIn={!!me} />
      </aside>
    </div>
  );
}
