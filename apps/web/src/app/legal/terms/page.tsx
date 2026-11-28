import Link from "next/link";
import { site } from "@/lib/site";

export const metadata = { title: "Terms of Service" };

export default function Terms() {
  return (
    <>
      <p className="eyebrow">Terms of Service</p>
      <h1>Terms of Service</h1>
      <p>These terms are an agreement between you and {site.operator} (“we”, “us”), which operates {site.name}. By creating an account or using {site.name} you agree to them, to our <Link href="/legal/community-guidelines">Community Guidelines</Link> and to our <Link href="/legal/privacy">Privacy Policy</Link>.</p>

      <h2>1. Who can use Campora</h2>
      <p>You must be at least {site.minAge} years old. You must give accurate information, keep your password secure and use only one personal account. Business accounts must represent a real business you&apos;re authorised to act for.</p>

      <h2>2. Student verification</h2>
      <p>Student features (campus posting, campus battles, leaderboards and the student directory) require verification. You must only submit genuine documents or institutional email addresses that belong to you. Verification expires and may need to be renewed. We may remove verification if we find it was obtained dishonestly or your student status has ended. Faking verification is grounds for suspension.</p>

      <h2>3. Your content</h2>
      <p>You keep ownership of what you post. You give us a worldwide, non-exclusive, royalty-free licence to host, store, transcode, display, distribute and promote your content on {site.name} and in promotion of {site.name} (for example, featuring a trending video), for as long as it stays on the service and for a reasonable period after deletion for backups and legal requirements. You confirm you have the rights to everything you post, including music and the consent of people who appear in it.</p>

      <h2>4. Acceptable use</h2>
      <p>You agree not to break the Community Guidelines, interfere with the service, scrape it, probe its security without permission, create accounts automatically, manipulate engagement or rankings, or use it for anything illegal under Nigerian law.</p>

      <h2>5. Moderation and enforcement</h2>
      <p>We may remove content, restrict features or suspend accounts that break these terms or the guidelines, or where required by law. We tell you about decisions affecting your content or account and you can appeal through the app. We may preserve content and account information and share it with law enforcement where the law requires.</p>

      <h2>6. Sponsored content and payments</h2>
      <p>Paid partnerships must be labelled as sponsored. Any future creator earnings, brand campaigns or paid features will have their own published eligibility rules and fees; we never guarantee income based on views.</p>

      <h2>7. Availability and changes</h2>
      <p>We work to keep {site.name} available but don&apos;t guarantee it will be uninterrupted or error-free. Features may change. We&apos;ll give notice in the app of material changes to these terms; continuing to use {site.name} after they take effect means you accept them.</p>

      <h2>8. Liability</h2>
      <p>To the extent the law allows, {site.name} is provided “as is”, and we are not liable for indirect or consequential losses, or for content posted by other users. Nothing in these terms limits rights you have under Nigerian consumer protection law that cannot be excluded.</p>

      <h2>9. Ending your account</h2>
      <p>You can delete your account at any time in Settings. We may suspend or end accounts that seriously or repeatedly break these terms.</p>

      <h2>10. Law and disputes</h2>
      <p>These terms are governed by the laws of the Federal Republic of Nigeria. We&apos;ll try to resolve any complaint informally first — contact <a href={`mailto:${site.supportEmail}`}>{site.supportEmail}</a>. Unresolved disputes go to the courts of Lagos State, Nigeria.</p>
    </>
  );
}
