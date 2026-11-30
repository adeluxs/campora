import Link from "next/link";
import type { Me } from "@/lib/types";
import { LogoutButton } from "./LogoutButton";

const items = [
  { href: "/", label: "Home", icon: "M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z" },
  { href: "/discover", label: "Discover", icon: "M11 4a7 7 0 1 0 4.9 12l4 4 1.4-1.4-4-4A7 7 0 0 0 11 4z" },
  { href: "/create", label: "Create", icon: "M12 5v14M5 12h14", create: true },
  { href: "/campus", label: "Campus", icon: "M12 3 2 8l10 5 10-5zM5 10v6c0 1.5 3 3 7 3s7-1.5 7-3v-6" },
  { href: "/me", label: "Profile", icon: "M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm-8 9c0-4 4-6 8-6s8 2 8 6" },
];

export function Nav({ me }: { me: Me | null }) {
  return (
    <>
      <aside className="sidenav" aria-label="Main">
        <Link href="/" className="wordmark" aria-label="Campora home">campora<span>.</span></Link>
        <nav>
          {items.map((i) => (
            <Link key={i.href} href={i.href === "/me" && me ? `/u/${me.username}` : i.href} className={i.create ? "nav-item create" : "nav-item"}>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d={i.icon} /></svg>
              <span>{i.label}</span>
            </Link>
          ))}
        </nav>
        <div className="sidenav-foot">
          {me?.permissions.includes("admin.access") && <Link href="/admin" className="nav-item">🛡️ <span>Admin</span></Link>}
          {me ? (
            <div className="me-row"><span className="muted">@{me.username}</span><LogoutButton /></div>
          ) : (
            <Link href="/login" className="btn primary block">Log in</Link>
          )}
          <div className="sidenav-links">
            <Link href="/legal/community-guidelines">Guidelines</Link><Link href="/legal/terms">Terms</Link>
            <Link href="/legal/privacy">Privacy</Link><Link href="/support">Help</Link>
          </div>
        </div>
      </aside>
      <nav className="bottomnav" aria-label="Main">
        {items.map((i) => (
          <Link key={i.href} href={i.href === "/me" && me ? `/u/${me.username}` : i.href} className={i.create ? "tab create" : "tab"} aria-label={i.label}>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d={i.icon} /></svg>
            {!i.create && <span>{i.label}</span>}
          </Link>
        ))}
      </nav>
    </>
  );
}
