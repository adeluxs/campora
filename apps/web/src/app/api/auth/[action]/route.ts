import { NextRequest, NextResponse } from "next/server";
import { API_URL, TOKEN_COOKIE } from "@/lib/api";

const cookieOptions = {
  httpOnly: true,
  sameSite: "lax" as const,
  secure: process.env.NODE_ENV === "production",
  path: "/",
  maxAge: 60 * 60 * 24 * 60,
};

/** Login / register / logout. The API token is kept in an httpOnly cookie and never reaches client JavaScript. */
export async function POST(req: NextRequest, { params }: { params: Promise<{ action: string }> }) {
  const { action } = await params;

  if (action === "logout") {
    const token = req.cookies.get(TOKEN_COOKIE)?.value;
    if (token) {
      await fetch(`${API_URL}/api/v1/auth/logout`, {
        method: "POST",
        headers: { Authorization: `Bearer ${token}`, Accept: "application/json" },
      }).catch(() => undefined);
    }
    const res = NextResponse.json({ success: true });
    res.cookies.delete(TOKEN_COOKIE);
    return res;
  }

  if (action !== "login" && action !== "register") {
    return NextResponse.json({ success: false, error: { code: "not_found", message: "Not found" } }, { status: 404 });
  }

  const body = await req.json().catch(() => ({}));
  const upstream = await fetch(`${API_URL}/api/v1/auth/${action}`, {
    method: "POST",
    headers: { "Content-Type": "application/json", Accept: "application/json", ...(req.headers.get("x-forwarded-for") ? { "X-Forwarded-For": req.headers.get("x-forwarded-for")! } : {}) },
    body: JSON.stringify({ ...body, device_name: "Campora Web" }),
  });
  const json = await upstream.json().catch(() => ({ success: false, error: { code: "bad_gateway", message: "API unavailable" } }));
  if (!upstream.ok || !json.success) {
    return NextResponse.json(json, { status: upstream.status || 502 });
  }
  const res = NextResponse.json({ success: true, data: { user: json.data.user } }, { status: upstream.status });
  res.cookies.set(TOKEN_COOKIE, json.data.token, cookieOptions);
  return res;
}
