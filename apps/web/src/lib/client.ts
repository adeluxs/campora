"use client";

import type { ApiEnvelope } from "./types";

/** Browser-side API call through the same-origin proxy. */
export async function call<T = unknown>(path: string, method = "GET", body?: unknown): Promise<ApiEnvelope<T>> {
  const res = await fetch(`/api/proxy${path}`, {
    method,
    headers: body ? { "Content-Type": "application/json" } : undefined,
    body: body ? JSON.stringify(body) : undefined,
  });
  const json = (await res.json().catch(() => ({ success: false, error: { code: "network", message: "Network error" } }))) as ApiEnvelope<T>;
  if (res.status === 401) {
    window.location.href = `/login?next=${encodeURIComponent(window.location.pathname)}`;
  }
  return json;
}
