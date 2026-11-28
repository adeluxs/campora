import { site } from "@/lib/site";

export const metadata = { title: "Community Guidelines" };

export default function Guidelines() {
  return (
    <>
      <p className="eyebrow">Community Guidelines</p>
      <h1>Keep campus fun — for everyone</h1>
      <p>Campora is where students share what makes campus life great: the comedy, the talent, the hustle, the knowledge. These rules apply to videos, captions, comments, profiles, events and messages. Breaking them can lead to removal, a temporary restriction or a permanent suspension.</p>

      <h2>1. Respect people on camera</h2>
      <ul>
        <li><strong>Get consent before you film someone</strong> in a private or embarrassing situation — hostels, toilets, lecture-room breakdowns, arguments, medical moments. Recording people without consent to mock them is removed.</li>
        <li><strong>No humiliation content.</strong> “Pranks” that frighten, injure or shame people, or videos made to ridicule a specific classmate or lecturer, are not allowed.</li>
        <li>If you appear in a video you didn&apos;t agree to, report it and choose <em>Non-consensual recording</em>. We prioritise these reports.</li>
      </ul>

      <h2>2. No harassment, bullying or threats</h2>
      <ul>
        <li>No targeted insults, pile-ons, slurs, body-shaming or repeated unwanted contact.</li>
        <li>No threats of violence, “cult” intimidation or encouraging others to harm someone.</li>
        <li>No hate based on ethnicity, tribe, religion, gender, disability, sexual orientation or nationality.</li>
      </ul>

      <h2>3. Protect private information</h2>
      <ul>
        <li>Don&apos;t post anyone&apos;s phone number, address, hostel room, matric number, exam results, ID card or private chats.</li>
        <li>Don&apos;t share leaked exam questions or answers.</li>
      </ul>

      <h2>4. Be honest</h2>
      <ul>
        <li>Don&apos;t impersonate another student, lecturer, university or brand.</li>
        <li>Don&apos;t make false allegations against real, identifiable people. Raise serious concerns with the institution or the police instead.</li>
        <li>Sponsored content must be labelled. Don&apos;t buy likes, views or followers, or use bots, multiple accounts or vote-trading to win challenges.</li>
      </ul>

      <h2>5. Keep it safe and legal</h2>
      <ul>
        <li>No sexual content or nudity. Nothing that sexualises anyone under 18 — this is reported to the authorities.</li>
        <li>No graphic violence, dangerous stunts, drugs sales, weapons, scams, “yahoo” fraud tutorials or get-rich-quick schemes.</li>
        <li>Content about self-harm or suicide is allowed only to support or raise awareness — never to encourage it.</li>
      </ul>

      <h2>6. Respect creators&apos; work</h2>
      <p>Only post content you made or have permission to use. Credit music and collaborators. Copyright owners can report infringement to <a href={`mailto:${site.safetyEmail}`}>{site.safetyEmail}</a>.</p>

      <h2>What happens when rules are broken</h2>
      <p>Depending on how serious it is and whether it has happened before, we may: hide a comment, remove a video, limit features temporarily, or suspend the account. You&apos;ll see the decision and the rule it relates to in your account, and you can appeal it once — a different moderator reviews every appeal.</p>
      <p>If someone is in immediate danger, contact local emergency services first.</p>
    </>
  );
}
