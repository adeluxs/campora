import "server-only";
import { cookies, headers as requestHeaders } from "next/headers";
import type { ApiEnvelope } from "./types";

export const API_URL = (process.env.CAMPORA_API_URL ?? "http://localhost:8000").replace(/\/$/, "");
export const TOKEN_COOKIE = "campora_token";

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string, public fields?: Record<string, string[]>) {
    super(message);
  }
}

/** Server-side call to the Laravel API. Sends the session token from the httpOnly cookie when present. */
export async function api<T>(path: string, init: RequestInit & { revalidate?: number } = {}): Promise<ApiEnvelope<T>> {
  const token = (await cookies()).get(TOKEN_COOKIE)?.value;
  const headers = new Headers(init.headers);
  headers.set("Accept", "application/json");
  if (init.body && !headers.has("Content-Type")) headers.set("Content-Type", "application/json");
  if (token) headers.set("Authorization", `Bearer ${token}`);
  // Pass the visitor's IP through so the API's per-IP rate limits and audit logs see the real client.
  const fwd = (await requestHeaders()).get("x-forwarded-for");
  if (fwd) headers.set("X-Forwarded-For", fwd);

  const res = await fetch(`${API_URL}/api/v1${path}`, {
    ...init,
    headers,
    // Personalised responses must never be shared between users.
    cache: token ? "no-store" : init.revalidate !== undefined ? "force-cache" : "no-store",
    next: !token && init.revalidate !== undefined ? { revalidate: init.revalidate } : undefined,
  });
  const body = (await res.json().catch(() => null)) as ApiEnvelope<T> | null;
  if (!res.ok || !body?.success) {
    throw new ApiError(res.status, body?.error?.code ?? "http_error", body?.error?.message ?? res.statusText, body?.error?.fields);
  }
  return body;
}

/** Like api() but returns null on 404 so pages can render notFound(). */
export async function apiOrNull<T>(path: string, init?: RequestInit & { revalidate?: number }) {
  try {
    return await api<T>(path, init);
  } catch (e) {
    if (e instanceof ApiError && (e.status === 404 || e.status === 403)) return null;
    throw e;
  }
}

export async function currentUser() {
  const token = (await cookies()).get(TOKEN_COOKIE)?.value;
  if (!token) return null;
  try {
    return (await api<import("./types").Me>("/auth/me")).data;
  } catch {
    return null;
  }
}
