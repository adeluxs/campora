import { redirect } from "next/navigation";
import { currentUser } from "@/lib/api";

export default async function MePage() {
  const me = await currentUser();
  redirect(me ? `/u/${me.username}` : "/login?next=/me");
}
