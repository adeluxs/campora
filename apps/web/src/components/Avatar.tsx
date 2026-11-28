import type { UserSummary } from "@/lib/types";

export function Avatar({ user, size = 40 }: { user: Pick<UserSummary, "name" | "avatar_url">; size?: number }) {
  const initials = user.name.split(" ").map((p) => p[0]).slice(0, 2).join("").toUpperCase();
  return user.avatar_url ? (
    // eslint-disable-next-line @next/next/no-img-element
    <img className="avatar" src={user.avatar_url} alt="" width={size} height={size} loading="lazy" />
  ) : (
    <span className="avatar fallback" style={{ width: size, height: size, fontSize: size * 0.38 }} aria-hidden="true">{initials}</span>
  );
}

export function Badges({ user }: { user: Pick<UserSummary, "is_verified_student" | "is_verified_creator" | "university"> }) {
  return (
    <>
      {user.is_verified_creator && <span className="badge creator" title="Verified creator">✓</span>}
      {user.is_verified_student && user.university && (
        <span className="badge student" title={`Verified student · ${user.university.short_name}`}>{user.university.short_name}</span>
      )}
    </>
  );
}
