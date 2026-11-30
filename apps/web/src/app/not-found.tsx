import Link from "next/link";

export default function NotFound() {
  return (
    <div className="feed-empty">
      <p className="eyebrow">404</p>
      <h1>This page went to lectures</h1>
      <p className="muted">It may have been removed, made private, or never existed.</p>
      <Link href="/" className="btn primary">Back to the feed</Link>
    </div>
  );
}
