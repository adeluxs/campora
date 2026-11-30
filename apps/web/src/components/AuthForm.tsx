"use client";

import Link from "next/link";
import { useState } from "react";

type Mode = "login" | "signup";

export function AuthForm({ mode, next }: { mode: Mode; next?: string }) {
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});
  const [busy, setBusy] = useState(false);

  const onSubmit = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setBusy(true);
    setError(null);
    const data = Object.fromEntries(new FormData(e.currentTarget));
    const res = await fetch(`/api/auth/${mode === "login" ? "login" : "register"}`, {
      method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(data),
    });
    const json = await res.json().catch(() => ({}));
    setBusy(false);
    if (!json.success) {
      setError(json.error?.message ?? "Something went wrong.");
      setFields(json.error?.fields ?? {});
      return;
    }
    // Only same-site paths: reject "//host" and "/\\host" (browsers treat both as another origin).
    const safeNext = next && /^\/(?![\/\\])/.test(next) && !next.includes("\\") ? next : "/";
    window.location.href = mode === "signup" ? "/verify?welcome=1" : safeNext;
  };

  const err = (k: string) => fields[k]?.[0] && <span className="field-error">{fields[k][0]}</span>;

  return (
    <form className="auth" onSubmit={onSubmit} noValidate>
      <h1>{mode === "login" ? "Welcome back" : "Join Campora"}</h1>
      <p className="muted">{mode === "login" ? "Log in with your email, phone or username." : "Watch, create and connect with your campus."}</p>
      {mode === "signup" && (
        <>
          <label>Full name<input name="name" required maxLength={80} autoComplete="name" />{err("name")}</label>
          <label>Username<input name="username" required minLength={3} maxLength={30} pattern="[A-Za-z0-9_.]+" autoComplete="username" />{err("username")}</label>
          <label>Email<input name="email" type="email" required autoComplete="email" />{err("email")}</label>
          <label>Date of birth<input name="date_of_birth" type="date" required />{err("date_of_birth")}</label>
        </>
      )}
      {mode === "login" && <label>Email, phone or username<input name="login" required autoComplete="username" />{err("login")}</label>}
      <label>Password<input name="password" type="password" required minLength={8} autoComplete={mode === "login" ? "current-password" : "new-password"} />{err("password")}</label>
      {error && <p className="error" role="alert">{error}</p>}
      <button className="btn primary block" disabled={busy}>{busy ? "Please wait…" : mode === "login" ? "Log in" : "Create account"}</button>
      <p className="muted small">
        {mode === "login" ? <>New here? <Link href="/signup">Create an account</Link></> : <>Already on Campora? <Link href="/login">Log in</Link></>}
      </p>
      {mode === "signup" && <p className="muted small">You must be 18 or older. By joining you agree to the <Link href="/legal/community-guidelines">Community Guidelines</Link>, <Link href="/legal/terms">Terms</Link> and <Link href="/legal/privacy">Privacy Policy</Link>.</p>}
    </form>
  );
}
