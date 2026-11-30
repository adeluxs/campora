import Link from "next/link";
import { VideoFeed } from "@/components/VideoFeed";
import { api, currentUser } from "@/lib/api";
import type { Video } from "@/lib/types";

export const dynamic = "force-dynamic";

export default async function HomePage({ searchParams }: { searchParams: Promise<{ tab?: string }> }) {
  const { tab } = await searchParams;
  const me = await currentUser();
  const following = tab === "following" && !!me;
  const source = following ? "/feed/following" : "/feed/for-you";
  const feed = await api<Video[]>(source).catch(() => null);

  return (
    <div className="home">
      <header className="feed-tabs">
        <Link href="/?tab=following" className={following ? "active" : ""} aria-current={following ? "page" : undefined}>Following</Link>
        <Link href="/" className={!following ? "active" : ""} aria-current={!following ? "page" : undefined}>For You</Link>
        <Link href="/discover" className="search-icon" aria-label="Search">⌕</Link>
      </header>
      {feed ? (
        <VideoFeed initial={feed.data} initialCursor={feed.meta?.next_cursor ?? null} source={source} signedIn={!!me} />
      ) : (
        <div className="feed-empty">
          <h2>We can&apos;t reach Campora right now</h2>
          <p>Check your connection and try again.</p>
        </div>
      )}
      {!me && (
        <div className="join-banner">
          <span><strong>Your campus has a voice.</strong> Join to like, comment and create.</span>
          <Link href="/signup" className="btn primary">Join Campora</Link>
        </div>
      )}
    </div>
  );
}
