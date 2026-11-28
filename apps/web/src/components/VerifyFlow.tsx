"use client";

import Link from "next/link";
import { useState } from "react";
import { call } from "@/lib/client";
import type { University } from "@/lib/types";

type Verification = { id: string; status: string; method: string; decision_reason: string | null; university: University | null };

export function VerifyFlow({ emailVerified, isStudent, universities, current }: {
  emailVerified: boolean; isStudent: boolean; universities: University[]; current: Verification | null;
}) {
  const [step, setStep] = useState<"email" | "student">(emailVerified ? "student" : "email");
  const [v, setV] = useState(current);
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [method, setMethod] = useState<"institutional_email" | "id_card">("id_card");

  const verifyEmail = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setBusy(true);
    const res = await call("/auth/email/verify", "POST", { code: new FormData(e.currentTarget).get("code") });
    setBusy(false);
    if (res.success) { setStep("student"); setMsg(null); } else setMsg(res.error?.message ?? "Invalid code");
  };

  const apply = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    setBusy(true);
    setMsg(null);
    const fd = new FormData(e.currentTarget);
    fd.set("method", method);
    const res = await fetch(v?.status === "needs_resubmission" ? `/api/proxy/verifications/${v.id}/resubmit` : "/api/proxy/verifications", { method: "POST", body: fd });
    const json = await res.json();
    setBusy(false);
    if (json.success) setV(json.data); else setMsg(json.error?.message ?? "Could not submit.");
  };

  const confirm = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!v) return;
    const res = await call<Verification>(`/verifications/${v.id}/confirm-email`, "POST", { code: new FormData(e.currentTarget).get("code") });
    if (res.success) setV(res.data); else setMsg(res.error?.message ?? "Invalid code");
  };

  if (step === "email") {
    return (
      <form className="auth" onSubmit={verifyEmail}>
        <h1>Check your email</h1>
        <p className="muted">We sent a 6-digit code to confirm your account.</p>
        <label>Code<input name="code" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} required autoComplete="one-time-code" /></label>
        {msg && <p className="error" role="alert">{msg}</p>}
        <button className="btn primary block" disabled={busy}>Verify email</button>
        <button type="button" className="link-btn" onClick={() => call("/auth/email/resend", "POST").then((r) => setMsg(r.success ? "New code sent." : r.error?.message ?? null))}>Resend code</button>
        <Link href="/" className="muted small">Skip for now</Link>
      </form>
    );
  }

  if (isStudent || v?.status === "approved") {
    return (
      <div className="auth">
        <h1>You&apos;re a verified student 🎓</h1>
        <p className="muted">You can now post to your campus, join campus battles and appear on leaderboards.</p>
        <Link href="/create" className="btn primary block">Create your first video</Link>
      </div>
    );
  }

  if (v && (v.status === "pending_review" || v.status === "awaiting_email_code")) {
    return v.status === "pending_review" ? (
      <div className="auth">
        <h1>Verification in review</h1>
        <p className="muted">A reviewer will check your evidence for {v.university?.name}. Your document is stored privately and deleted after review.</p>
        <Link href="/" className="btn block">Back to feed</Link>
      </div>
    ) : (
      <form className="auth" onSubmit={confirm}>
        <h1>Confirm your student email</h1>
        <p className="muted">Enter the code we sent to your institutional email.</p>
        <label>Code<input name="code" inputMode="numeric" maxLength={6} required autoComplete="one-time-code" /></label>
        {msg && <p className="error" role="alert">{msg}</p>}
        <button className="btn primary block">Confirm</button>
      </form>
    );
  }

  return (
    <form className="auth" onSubmit={apply} encType="multipart/form-data">
      <h1>Verify your student status</h1>
      <p className="muted">Verified students unlock campus posting, battles and leaderboards. Your ID is never shown publicly.</p>
      {v?.status === "needs_resubmission" && <p className="error">Reviewer note: {v.decision_reason}</p>}
      {v?.status === "rejected" && <p className="error">Previous application rejected: {v.decision_reason}</p>}
      {v?.status !== "needs_resubmission" && (
        <>
          <label>University
            <select name="university_id" required defaultValue="">
              <option value="" disabled>Select your campus</option>
              {universities.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
            </select>
          </label>
          <fieldset className="segmented">
            <legend>Method</legend>
            <label><input type="radio" checked={method === "id_card"} onChange={() => setMethod("id_card")} /> Student ID card</label>
            <label><input type="radio" checked={method === "institutional_email"} onChange={() => setMethod("institutional_email")} /> School email</label>
          </fieldset>
        </>
      )}
      {method === "institutional_email" && v?.status !== "needs_resubmission" ? (
        <label>Institutional email<input name="institutional_email" type="email" required placeholder="you@student.school.edu.ng" /></label>
      ) : (
        <label>Photo of your student ID<input name="document" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required /></label>
      )}
      {msg && <p className="error" role="alert">{msg}</p>}
      <button className="btn primary block" disabled={busy}>{busy ? "Submitting…" : "Submit for verification"}</button>
    </form>
  );
}
