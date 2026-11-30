# Privacy review against the Nigeria Data Protection Act 2023 and GAID 2025

Date: 28 November 2026. This is an engineering review of how Campora handles personal data, written to help you and
your lawyer. **It is not legal advice.** Have a Nigerian data-protection lawyer or licensed Data Protection Compliance
Organisation (DPCO) confirm the items marked *Legal*.

## Framework

- The Nigeria Data Protection Act 2023 (NDPA) is enforced by the Nigeria Data Protection Commission (NDPC).
- The NDPC's General Application and Implementation Directive (GAID) 2025 was issued on 20 March 2025, took effect on 19 September 2025, and replaced the NDPR 2019 and its Implementation Framework.
- Commonly cited obligations: registration with the NDPC where you are a controller "of major importance", annual Compliance Audit Returns through a licensed auditor, appointing a Data Protection Officer (DPO) with semi-annual reports, DPIAs before high-risk processing, and notifying the NDPC of personal data breaches within 72 hours.

## Biggest finding: age (fixed by default)

Under the NDPA a child is anyone under 18 (by reference to the Child's Rights Act). For a child, consent must come from a parent or legal guardian, and the controller must apply appropriate mechanisms to verify age and consent. Many first-year students are 16–17, and Campora relies on consent for student verification.
**Change made:** the default minimum age is now 18 (`CAMPORA_MIN_AGE`). Lowering it later needs a parental-consent and verification flow plus legal sign-off.

## What Campora processes and how the code handles it

| Data | Purpose / basis | Safeguards in code |
|---|---|---|
| Account identity (name, username, email/phone, DOB, password hash) | Contract | Password hashing; DOB used only for the age gate and never shown publicly |
| Student ID images, institutional email, matric number | Consent (student verification) | Private storage; signed 5-minute reviewer links; every view audited; auto-deleted 30 days after a decision; matric number stored only as a keyed hash; verification expires after 12 months |
| Content and social graph | Contract | Visibility controls, private accounts, blocks/mutes, directory opt-in (off by default) |
| Viewing signals, IP, device sessions, push tokens | Legitimate interest (security, ranking); consent for push | Push permission requested in-app; users can switch push off; device sessions visible and revocable |
| Reports, moderation actions, appeals, audit logs | Legitimate interest / legal obligation | Role-restricted access; audit trail |

Data subject rights in the product: access/correction (profile, settings, sessions), deletion (in-app account deletion — profile anonymised immediately, videos removed from view), consent withdrawal (cancel verification), objection (not-interested, private account). Portability/export: **not built yet** (handle by email for now — see actions).

## Processors and transfers outside Nigeria

Vultr (hosting, and video storage while `VIDEO_PROVIDER=local`), Brevo (email), Google Firebase (push), Sentry (errors); Cloudflare or Mux only if you switch video to them. All may process data outside Nigeria. *Legal:* put data processing agreements in place with each, and document the transfer basis the NDPA allows. Prefer hosting the database in a region your lawyer is comfortable with.

## Actions before public launch

1. *Legal* — Decide whether Campora is a data controller "of major importance" and, if so, register with the NDPC and plan the Compliance Audit Return.
2. *Legal* — Appoint a DPO (can be an external DPCO for a small team) and publish the DPO contact in the Privacy Policy (`NEXT_PUBLIC_PRIVACY_EMAIL`).
3. Run a DPIA covering student-ID verification and recommendation profiling *before* launch; the table above is a starting point.
4. Signed DPAs with Vultr, Brevo, Google and Sentry (plus Cloudflare/Mux if used); keep a record of processing activities.
5. Breach response: who decides, who notifies the NDPC within 72 hours, and how affected users are told. Sentry alerts, uptime monitors and audit logs are the detection inputs.
6. Build a self-service data export, or commit to answering export requests by email within the statutory time limit.
7. Have the lawyer review `apps/web/src/app/legal/*` (Privacy Policy, Terms, Community Guidelines) and fill in the operator details in `apps/web/src/lib/site.ts` / env vars.
8. Retention periods in the Privacy Policy match the system: evidence purged 30 days after decision; deleted accounts permanently purged after 90 days (`accounts:purge-deleted`, daily), except accounts under an open safety report.
