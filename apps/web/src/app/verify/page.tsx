import { redirect } from "next/navigation";
import { VerifyFlow } from "@/components/VerifyFlow";
import { api, currentUser } from "@/lib/api";
import type { University } from "@/lib/types";

export const metadata = { title: "Verify" };

type Verification = { id: string; status: string; method: string; decision_reason: string | null; university: University | null; expires_at: string | null };

export default async function VerifyPage({ searchParams }: { searchParams: Promise<{ welcome?: string }> }) {
  const me = await currentUser();
  if (!me) redirect("/login?next=/verify");
  const [{ welcome }, unis, mine] = await Promise.all([
    searchParams,
    api<University[]>("/universities").catch(() => ({ data: [] as University[] })),
    api<Verification[]>("/verifications").catch(() => ({ data: [] as Verification[] })),
  ]);
  return (
    <div className="page narrow">
      {welcome && <p className="eyebrow">Welcome to Campora, @{me.username}</p>}
      <VerifyFlow emailVerified={me.email_verified} isStudent={me.is_verified_student} universities={unis.data} current={mine.data[0] ?? null} />
    </div>
  );
}
