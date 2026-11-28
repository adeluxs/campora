import { notFound } from "next/navigation";
import { VideoGrid } from "@/components/VideoGrid";
import { apiOrNull } from "@/lib/api";
import { compact } from "@/lib/format";
import type { Video } from "@/lib/types";

export async function generateMetadata({ params }: { params: Promise<{ tag: string }> }) {
  return { title: `#${(await params).tag}` };
}

export default async function TagPage({ params }: { params: Promise<{ tag: string }> }) {
  const { tag } = await params;
  const res = await apiOrNull<Video[]>(`/hashtags/${encodeURIComponent(tag)}`);
  if (!res) notFound();
  return (
    <div className="page">
      <header className="page-head"><p className="eyebrow">Hashtag</p><h1>#{tag}</h1><p className="muted">{compact(Number(res.meta?.videos_count ?? 0))} videos</p></header>
      <VideoGrid videos={res.data} />
    </div>
  );
}
