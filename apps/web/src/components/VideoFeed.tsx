"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import type { Video } from "@/lib/types";
import { call } from "@/lib/client";
import { compact } from "@/lib/format";
import { Avatar, Badges } from "./Avatar";

type Props = { initial: Video[]; initialCursor: string | null; source: string; signedIn: boolean };

/** Full-screen vertical feed: snap scrolling, autoplay of the visible video, infinite loading, watch signals. */
export function VideoFeed({ initial, initialCursor, source, signedIn }: Props) {
  const [videos, setVideos] = useState(initial);
  const [cursor, setCursor] = useState(initialCursor);
  const [loading, setLoading] = useState(false);
  const sentinel = useRef<HTMLDivElement>(null);

  const loadMore = useCallback(async () => {
    if (!cursor || loading) return;
    setLoading(true);
    const res = await call<Video[]>(`${source}${source.includes("?") ? "&" : "?"}cursor=${encodeURIComponent(cursor)}`);
    if (res.success) {
      setVideos((v) => [...v, ...res.data.filter((n) => !v.some((o) => o.id === n.id))]);
      setCursor(res.meta?.next_cursor ?? null);
    }
    setLoading(false);
  }, [cursor, loading, source]);

  useEffect(() => {
    const el = sentinel.current;
    if (!el) return;
    const io = new IntersectionObserver((e) => e[0].isIntersecting && loadMore(), { rootMargin: "800px" });
    io.observe(el);
    return () => io.disconnect();
  }, [loadMore]);

  if (!videos.length) {
    return (
      <div className="feed-empty">
        <h2>Nothing here yet</h2>
        <p>Follow creators or explore campuses to fill your feed.</p>
        <Link className="btn primary" href="/discover">Discover creators</Link>
      </div>
    );
  }

  return (
    <div className="feed" role="feed" aria-busy={loading}>
      {videos.map((v) => <Slide key={v.id} video={v} signedIn={signedIn} />)}
      <div ref={sentinel} className="feed-sentinel">{loading ? "Loading…" : cursor ? "" : "You're all caught up ✨"}</div>
    </div>
  );
}

function Slide({ video, signedIn }: { video: Video; signedIn: boolean }) {
  const ref = useRef<HTMLElement>(null);
  const player = useRef<HTMLVideoElement>(null);
  const watched = useRef({ start: 0, total: 0 });
  const [state, setState] = useState({ liked: video.viewer?.liked ?? false, saved: video.viewer?.bookmarked ?? false, likes: video.stats.likes, saves: video.stats.bookmarks });
  const [paused, setPaused] = useState(false);
  const [muted, setMuted] = useState(true);
  const [playable, setPlayable] = useState(true);

  // Attach HLS (hls.js where the browser has no native HLS support).
  useEffect(() => {
    const el = player.current;
    const src = video.playback.hls_url;
    if (!el || !src) return setPlayable(false);
    if (el.canPlayType("application/vnd.apple.mpegurl")) {
      el.src = src;
      return;
    }
    let hls: import("hls.js").default | undefined;
    import("hls.js").then(({ default: Hls }) => {
      if (!Hls.isSupported()) return setPlayable(false);
      hls = new Hls({ capLevelToPlayerSize: true, maxBufferLength: 10 });
      hls.on(Hls.Events.ERROR, (_e, d) => d.fatal && setPlayable(false));
      hls.loadSource(src);
      hls.attachMedia(el);
    });
    return () => hls?.destroy();
  }, [video.playback.hls_url]);

  // Play when mostly visible; pause and report watch time when scrolled away.
  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    const io = new IntersectionObserver(([entry]) => {
      const p = player.current;
      if (entry.intersectionRatio >= 0.6) {
        watched.current.start = performance.now();
        p?.play().catch(() => undefined);
      } else if (watched.current.start) {
        p?.pause();
        watched.current.total += performance.now() - watched.current.start;
        watched.current.start = 0;
        const ms = Math.round(watched.current.total);
        if (ms > 1000) {
          navigator.sendBeacon?.(`/api/proxy/videos/${video.id}/views`, new Blob([JSON.stringify({ watch_ms: ms })], { type: "application/json" }));
          watched.current.total = 0;
        }
      }
    }, { threshold: [0, 0.6] });
    io.observe(el);
    return () => io.disconnect();
  }, [video.id]);

  const requireAuth = () => {
    if (!signedIn) window.location.href = `/login?next=/v/${video.id}`;
    return signedIn;
  };

  const toggleLike = async () => {
    if (!requireAuth()) return;
    const next = !state.liked;
    setState((s) => ({ ...s, liked: next, likes: s.likes + (next ? 1 : -1) }));
    const res = await call<{ stats: { likes: number } }>(`/videos/${video.id}/like`, next ? "PUT" : "DELETE");
    if (res.success) setState((s) => ({ ...s, likes: res.data.stats.likes }));
    else setState((s) => ({ ...s, liked: !next, likes: s.likes + (next ? -1 : 1) }));
  };

  const toggleSave = async () => {
    if (!requireAuth()) return;
    const next = !state.saved;
    setState((s) => ({ ...s, saved: next, saves: s.saves + (next ? 1 : -1) }));
    await call(`/videos/${video.id}/bookmark`, next ? "PUT" : "DELETE");
  };

  const share = async () => {
    const url = `${window.location.origin}/v/${video.id}`;
    const text = video.caption ?? "Watch this on Campora";
    let channel = "link";
    if (navigator.share) {
      await navigator.share({ url, text }).catch(() => undefined);
      channel = "other";
    } else {
      await navigator.clipboard?.writeText(url);
      window.open(`https://wa.me/?text=${encodeURIComponent(`${text} ${url}`)}`, "_blank", "noopener");
      channel = "whatsapp";
    }
    call(`/videos/${video.id}/share`, "POST", { channel });
  };

  const togglePlay = () => {
    const p = player.current;
    if (!p) return;
    if (p.paused) { p.play().catch(() => undefined); setPaused(false); } else { p.pause(); setPaused(true); }
  };

  return (
    <article ref={ref} className="slide" aria-label={`Video by ${video.creator.username}`}>
      <div className="stage" onClick={togglePlay}>
        {playable ? (
          <video ref={player} poster={video.playback.thumbnail_url ?? undefined} muted={muted} loop playsInline preload="metadata" />
        ) : (
          // eslint-disable-next-line @next/next/no-img-element
          video.playback.thumbnail_url ? <img src={video.playback.thumbnail_url} alt="" /> : <div className="stage-fallback" />
        )}
        {paused && <span className="paused" aria-hidden="true">▶</span>}
        <button className="mute" onClick={(e) => { e.stopPropagation(); setMuted((m) => !m); }} aria-label={muted ? "Unmute" : "Mute"}>
          {muted ? "🔇" : "🔊"}
        </button>
      </div>

      <div className="overlay">
        <div className="meta">
          <Link href={`/u/${video.creator.username}`} className="creator">
            <Avatar user={video.creator} size={36} />
            <strong>@{video.creator.username}</strong>
            <Badges user={video.creator} />
          </Link>
          {video.is_sponsored && <span className="sponsored inline">Sponsored</span>}
          {video.caption && <p className="caption">{renderCaption(video.caption)}</p>}
          <div className="chips">
            {video.university && <Link href={`/campus/${video.university.slug}`} className="chip uni">🎓 {video.university.short_name}</Link>}
            {video.category && <span className="chip">{video.category.name}</span>}
            {video.sound && <span className="chip">♪ {video.sound.title}</span>}
          </div>
        </div>
        <div className="rail">
          <button onClick={toggleLike} aria-pressed={state.liked} aria-label="Like" className={state.liked ? "on" : ""}>
            <span>♥</span><small>{compact(state.likes)}</small>
          </button>
          <Link href={`/v/${video.id}#comments`} aria-label="Comments"><span>💬</span><small>{compact(video.stats.comments)}</small></Link>
          <button onClick={toggleSave} aria-pressed={state.saved} aria-label="Save" className={state.saved ? "on" : ""}>
            <span>🔖</span><small>{compact(state.saves)}</small>
          </button>
          <button onClick={share} aria-label="Share"><span>↗</span><small>{compact(video.stats.shares)}</small></button>
        </div>
      </div>
    </article>
  );
}

function renderCaption(text: string) {
  return text.split(/(#[\p{L}\p{N}_]+|@[A-Za-z0-9_.]+)/u).map((part, i) => {
    if (part.startsWith("#")) return <Link key={i} href={`/tag/${part.slice(1).toLowerCase()}`}>{part}</Link>;
    if (part.startsWith("@")) return <Link key={i} href={`/u/${part.slice(1).toLowerCase()}`}>{part}</Link>;
    return part;
  });
}
