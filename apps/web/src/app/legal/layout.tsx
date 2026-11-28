import Link from "next/link";
import { site } from "@/lib/site";

export default function LegalLayout({ children }: { children: React.ReactNode }) {
  return (
    <div className="page legal">
      <nav className="pill-row" aria-label="Policies">
        <Link className="pill" href="/legal/community-guidelines">Community Guidelines</Link>
        <Link className="pill" href="/legal/terms">Terms of Service</Link>
        <Link className="pill" href="/legal/privacy">Privacy Policy</Link>
        <Link className="pill" href="/support">Help & Support</Link>
      </nav>
      <article className="prose">{children}</article>
      <p className="muted small">Last updated {site.lastUpdated}. Operated by {site.operator}, {site.address}.</p>
    </div>
  );
}
