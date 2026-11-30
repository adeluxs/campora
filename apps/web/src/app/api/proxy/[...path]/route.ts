import { NextRequest, NextResponse } from "next/server";
import { API_URL, TOKEN_COOKIE } from "@/lib/api";

/**
 * Same-origin proxy for client-side mutations (like, follow, comment...). Attaches the httpOnly session token.
 * Only /api/v1 paths are forwarded, and auth endpoints that mint tokens are excluded.
 */
async function forward(req: NextRequest, { params }: { params: Promise<{ path: string[] }> }) {
  const { path } = await params;
  const joined = path.join("/");
  if (!/^[a-z0-9\-_/]+$/i.test(joined) || /^auth\/(login|register|google)/.test(joined) || joined.includes("..")) {
    return NextResponse.json({ success: false, error: { code: "forbidden", message: "Not allowed" } }, { status: 403 });
  }
  // Defence in depth on top of SameSite=Lax: refuse cross-origin state changes.
  const origin = req.headers.get("origin");
  if (req.method !== "GET" && origin && new URL(origin).host !== req.headers.get("host")) {
    return NextResponse.json({ success: false, error: { code: "forbidden", message: "Cross-origin request refused" } }, { status: 403 });
  }
  const token = req.cookies.get(TOKEN_COOKIE)?.value;
  const headers: Record<string, string> = { Accept: "application/json" };
  if (token) headers.Authorization = `Bearer ${token}`;
  const fwd = req.headers.get("x-forwarded-for");
  if (fwd) headers["X-Forwarded-For"] = fwd;
  const ct = req.headers.get("content-type");
  if (ct) headers["Content-Type"] = ct;

  const upstream = await fetch(`${API_URL}/api/v1/${joined}${req.nextUrl.search}`, {
    method: req.method,
    headers,
    body: ["GET", "HEAD"].includes(req.method) ? undefined : await req.arrayBuffer(),
    cache: "no-store",
  });
  return new NextResponse(upstream.body, {
    status: upstream.status,
    headers: { "Content-Type": upstream.headers.get("content-type") ?? "application/json", "Cache-Control": "no-store" },
  });
}

export { forward as GET, forward as POST, forward as PUT, forward as PATCH, forward as DELETE };
