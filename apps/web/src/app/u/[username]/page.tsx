import Link from "next/link";
import { notFound } from "next/navigation";
import { Avatar, Badges } from "@/components/Avatar";
import { FollowButton } from "@/components/FollowButton";
import { VideoGrid } from "@/components/VideoGrid";
import { apiOrNull } from "@/lib/api";
import { compact } from "@/lib/format";
import type { Profile, Video } from "@/lib/types";

export async function generateMetadata({ params }: { params: Promise<{ username: string }> }) {
  const res = await apiOrNull<Profile>(`/users/${(await params).username}`);
  return res ? { title: `${res.data.name} (@${res.data.username})`, description: res.data.bio ?? undefined } : {};
}

export default async function ProfilePage({ params }: { params: Promise<{ username: string }> }) {
  const { username } = await params;
  const [profile, videos] = await Promise.all([apiOrNull<Profile>(`/users/${username}`), apiOrNull<Video[]>(`/users/${username}/videos`)]);
  if (!profile) notFound();
  const p = profile.data;
  const isSelf = p.viewer?.is_self;
  const isPrivate = videos?.meta?.private === true;

  return (
    <div className="page">
      <header className="profile">
        <Avatar user={p} size={96} />
        <h1>@{p.username} <Badges user={p} /></h1>
        <p className="muted">{p.name}{p.university && p.is_verified_student ? <> · <Link href={`/campus/${p.university.slug}`}>{p.university.short_name}</Link></> : null}</p>
        <dl className="stats">
          <div><dt>Following</dt><dd>{compact(p.stats.following)}</dd></div>
          <div><dt>Followers</dt><dd>{compact(p.stats.followers)}</dd></div>
          <div><dt>Likes</dt><dd>{compact(p.stats.likes)}</dd></div>
        </dl>
        {p.bio && <p className="bio">{p.bio}</p>}
        <div className="actions">
          {isSelf ? (
            <>
              <Link href="/studio" className="btn">Creator studio</Link>
              {!p.is_verified_student && <Link href="/verify" className="btn">Verify student status</Link>}
            </>
          ) : (
            <FollowButton username={p.username} initial={p.viewer?.following ?? false} signedIn={!!p.viewer} />
          )}
        </div>
      </header>
      {isPrivate ? <p className="empty">🔒 This account is private.</p> : <VideoGrid videos={videos?.data ?? []} />}
    </div>
  );
}
