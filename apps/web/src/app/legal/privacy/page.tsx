import { site } from "@/lib/site";

export const metadata = { title: "Privacy Policy" };

export default function Privacy() {
  return (
    <>
      <p className="eyebrow">Privacy Policy</p>
      <h1>Privacy Policy</h1>
      <p>{site.operator} (“we”) is the data controller for {site.name}. This policy explains what personal data we collect, why, how long we keep it and your rights under the Nigeria Data Protection Act 2023 (NDPA). Questions or requests: <a href={`mailto:${site.privacyEmail}`}>{site.privacyEmail}</a>.</p>

      <h2>What we collect</h2>
      <table className="table">
        <thead><tr><th>Data</th><th>Why</th><th>Legal basis</th></tr></thead>
        <tbody>
          <tr><td>Name, username, email or phone, password (stored hashed), date of birth</td><td>Create and secure your account; confirm you meet the minimum age</td><td>Contract</td></tr>
          <tr><td>Profile details, videos, captions, comments, likes, follows</td><td>Run the social features you use</td><td>Contract</td></tr>
          <tr><td>Student verification: university, institutional email or a photo of your student ID, matric number (stored only as a one-way hash)</td><td>Confirm you are a student before unlocking student features</td><td>Consent</td></tr>
          <tr><td>Watch time, completions, likes and “not interested” signals</td><td>Rank your For You feed and keep it varied</td><td>Legitimate interest</td></tr>
          <tr><td>Device sessions, IP address, push-notification token, error reports</td><td>Security, preventing abuse, delivering notifications, fixing bugs</td><td>Legitimate interest / consent for push</td></tr>
          <tr><td>Reports, moderation decisions and appeals</td><td>Keep the community safe and give you a fair process</td><td>Legitimate interest / legal obligation</td></tr>
        </tbody>
      </table>

      <h2>Student ID documents</h2>
      <p>ID photos are stored in private storage that is never publicly reachable. Only trained reviewers with a specific permission can view them, through links that expire after a few minutes, and every view is logged. Documents are deleted automatically 30 days after a decision. Your ID is never shown on your profile — only a “verified student” badge and your university.</p>

      <h2>Who we share data with</h2>
      <p>We don&apos;t sell personal data. We use service providers that process data on our behalf under contract: our cloud server provider (which also stores videos), email delivery (Brevo), push notifications (Google Firebase) and error monitoring (Sentry). If we move video hosting to a specialist provider, we will update this list. Some of these process data outside Nigeria; we rely on the safeguards permitted by the NDPA for such transfers. We share data with authorities only when the law requires it.</p>

      <h2>What other people can see</h2>
      <p>Public videos, your username, name, avatar, bio, follower counts and (if verified) your university are public. You can make your account private, limit who can comment, and choose whether verified students at your campus can find you in the campus directory (off by default).</p>

      <h2>How long we keep data</h2>
      <ul>
        <li>Account data: while your account exists. When you delete it, we immediately anonymise your profile and remove your videos from view, then delete remaining data within 90 days unless we must keep it longer by law or for an open safety investigation.</li>
        <li>Verification documents: 30 days after a decision. Verification status: until it expires (12 months) or you delete your account.</li>
        <li>Viewing signals: up to 12 months. Security logs and audit records: up to 2 years.</li>
      </ul>

      <h2>Your rights</h2>
      <p>Under the NDPA you can ask to access, correct, delete or receive a copy of your data, object to or restrict certain processing, and withdraw consent at any time (for example, by cancelling a verification). Many of these are available directly in Settings; for anything else email <a href={`mailto:${site.privacyEmail}`}>{site.privacyEmail}</a>. We respond within the time the law requires. You can also complain to the Nigeria Data Protection Commission (NDPC).</p>

      <h2>Children</h2>
      <p>{site.name} is for people aged {site.minAge} and over. We do not knowingly collect data from children; if we learn an account belongs to someone under {site.minAge}, we close it and delete its data.</p>

      <h2>Security and breaches</h2>
      <p>We use encryption in transit, hashed passwords and one-time codes, role-based staff access and audit logs. If a breach is likely to put your rights at risk, we will notify the NDPC within 72 hours and tell affected users without undue delay.</p>

      <h2>Changes</h2>
      <p>We&apos;ll notify you in the app before material changes to this policy take effect.</p>
    </>
  );
}
