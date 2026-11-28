import Link from "next/link";
import { site } from "@/lib/site";

export const metadata = { title: "Help & Support" };

const FAQ = [
  ["How do I get the student badge?", "Go to your profile → Verify student status. Use your school email if your campus supports it, or upload a clear photo of your student ID. Reviews usually take a day or two."],
  ["My video is stuck on processing", "Processing usually takes under a minute. If it fails, you'll see the reason in Creator Studio. Videos must be 15 seconds to 3 minutes, MP4 or MOV."],
  ["My upload stopped when my data went off", "Uploads resume automatically. Reopen the Create page, pick the same video and tap Upload — it continues from where it stopped."],
  ["Someone posted a video of me without permission", "Open the video, tap Report and choose “Non-consensual recording”. These reports are reviewed first and the video is hidden while we look at it."],
  ["Why was my video removed?", "Profile → Moderation decisions shows the reason and the rule. You can appeal once; a different moderator reviews it."],
  ["How do I delete my account?", "Settings → Delete account. Your profile is anonymised immediately and your videos are removed from view."],
];

export default function Support() {
  return (
    <div className="page legal">
      <article className="prose">
        <p className="eyebrow">Help & Support</p>
        <h1>How can we help?</h1>
        {FAQ.map(([q, a]) => <details key={q} className="card"><summary><strong>{q}</strong></summary><p>{a}</p></details>)}
        <h2>Contact us</h2>
        <ul>
          <li>General help: <a href={`mailto:${site.supportEmail}`}>{site.supportEmail}</a></li>
          <li>Safety, harassment and copyright: <a href={`mailto:${site.safetyEmail}`}>{site.safetyEmail}</a> (or use Report in the app — it&apos;s faster)</li>
          <li>Privacy and data requests: <a href={`mailto:${site.privacyEmail}`}>{site.privacyEmail}</a></li>
        </ul>
        <p>If someone is in immediate danger, contact local emergency services first.</p>
        <p className="muted">Read our <Link href="/legal/community-guidelines">Community Guidelines</Link>, <Link href="/legal/terms">Terms</Link> and <Link href="/legal/privacy">Privacy Policy</Link>.</p>
      </article>
    </div>
  );
}
