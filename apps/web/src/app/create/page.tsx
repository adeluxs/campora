import Link from "next/link";
import { redirect } from "next/navigation";
import { BecomeCreatorButton, CreateFlow } from "@/components/CreateFlow";
import { api, currentUser } from "@/lib/api";

export const metadata = { title: "Create" };

export default async function CreatePage() {
  const me = await currentUser();
  if (!me) redirect("/login?next=/create");
  if (!me.can_publish) {
    return (
      <div className="page narrow">
        <div className="auth">
          <h1>Start creating</h1>
          <p className="muted">Verify your student status to post to your campus — or create as an independent creator.</p>
          {!me.email_verified && <Link href="/verify" className="btn primary block">Verify your email first</Link>}
          {me.email_verified && <Link href="/verify" className="btn primary block">Verify student status</Link>}
          {me.email_verified && <BecomeCreator />}
        </div>
      </div>
    );
  }
  const cats = await api<{ id: number; slug: string; name: string }[]>("/categories").catch(() => ({ data: [] }));
  return <div className="page narrow"><CreateFlow categories={cats.data} campus={me.is_verified_student ? me.university ?? null : null} /></div>;
}

function BecomeCreator() {
  return (
    <div className="inline-form">
      <p className="muted small">Independent creators can publish publicly but don&apos;t get student-only features.</p>
      <BecomeCreatorButton />
    </div>
  );
}
