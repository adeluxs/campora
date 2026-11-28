"use client";

import { useState } from "react";
import { call } from "@/lib/client";

export function FollowButton({ username, initial, signedIn }: { username: string; initial: boolean; signedIn: boolean }) {
  const [following, setFollowing] = useState(initial);
  const [busy, setBusy] = useState(false);
  return (
    <button
      className={following ? "btn" : "btn primary"}
      disabled={busy}
      onClick={async () => {
        if (!signedIn) return void (window.location.href = `/login?next=/u/${username}`);
        setBusy(true);
        const res = await call(`/users/${username}/follow`, following ? "DELETE" : "PUT");
        if (res.success) setFollowing(!following);
        setBusy(false);
      }}
    >
      {following ? "Following" : "Follow"}
    </button>
  );
}
