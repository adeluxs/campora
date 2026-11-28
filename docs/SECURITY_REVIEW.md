# Security review — 28 November 2026

Scope: Laravel API, Next.js web app (including the admin area and server-side proxy), Flutter app, deploy scripts.
Method: manual code review of authentication, authorization, input handling, data exposure, abuse paths and
infrastructure, plus the automated tests (63 API tests, browser end-to-end runs). This is an internal review, not a
penetration test; commission an independent test before public launch.

## Fixed during this review

| # | Severity | Issue | Fix |
|---|---|---|---|
| 1 | High | **Private accounts were not private**: their public videos appeared in feeds, search and direct links. | Visibility check and feed queries now exclude private accounts' videos for non-followers. Test added. |
| 2 | High | **Rate limits would apply to all web users together in production**: behind Nginx/Next.js every request looked like it came from 127.0.0.1, so one person hitting the login limit would lock everyone out (and audit IPs were useless). | Laravel trusts only localhost proxies; Next.js forwards the visitor IP; the web server talks to the API on an internal 127.0.0.1:8081 listener. Direct clients can't spoof `X-Forwarded-For` because their connections are not from a trusted proxy. |
| 3 | Medium | Open redirect after login via `?next=/\evil.com`. | Only same-site paths are accepted (rejects `//` and backslashes). |
| 4 | Medium | Avatar/website/event URLs accepted `http:` (mixed content, tracking pixels). | `https` only. Test added. |
| 5 | Medium | PDF evidence opened inline on the site's origin. | Non-image evidence is served as a download with a sandboxing CSP. |
| 6 | Low | Web proxy forwarded `auth/google` (token would reach browser JavaScript). | Blocked in the proxy; tokens only ever live in the httpOnly cookie. |
| 7 | Low | No security headers on the web app. | `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`; HSTS at Nginx. |
| 8 | Info | Minimum age 16 conflicted with the NDPA child-consent rule. | Default raised to 18 (see privacy review). |

## Controls verified

- **Authentication**: hashed passwords; Sanctum tokens per device, 60-day expiry, revocable; httpOnly `SameSite=Lax` cookie on web plus an Origin check on the proxy; OTPs hashed, 10-minute expiry, 5 attempts, 60-second resend cool-down; password reset doesn't reveal whether an email exists and revokes all sessions.
- **Authorization**: every admin route is behind a named permission checked server-side; staff can't change their own roles, review their own verification, decide appeals on their own decisions, or restrict other staff unless super admin; ownership checks on videos, comments, verifications and appeals (IDOR tests).
- **Student evidence**: private disk, never in public responses, 5-minute relative-signed links that also require the reviewer permission, every view audited, deleted 30 days after decision, matric numbers stored only as HMAC.
- **Video pipeline**: uploads go directly to the provider with size/type/duration limits; webhooks need a valid HMAC signature and a fresh timestamp and are idempotent; the fake provider refuses to run in production.
- **Input/output**: validation on every write; search wildcards escaped; React escapes all user text; UUID route constraints (no 500s on bad IDs); stable JSON error envelope without stack traces when `APP_DEBUG=false`.
- **Abuse**: per-user/IP rate limits on auth, OTP, uploads, interactions, comments, reports, search; idempotent likes/follows; notification de-duplication; daily upload cap; report escalation pulls high-risk videos from distribution pending review.
- **Infrastructure**: firewall allows only SSH/HTTP/HTTPS; Postgres and Redis bound to localhost, Redis password; HTTPS via Let's Encrypt; deploy user has sudo only for two exact reload commands; secrets in root/owner-only files; encrypted backups with a verified restore.

## Before launch (open items)

1. Independent penetration test of the API and admin area.
2. Turn on 2-factor authentication for staff accounts (not built yet) — until then use long unique passwords and keep the number of admins small.
3. SSH hardening: key-only login, disable root SSH login (`PermitRootLogin no`).
4. Store the Firebase service-account key and backup passphrase in a password manager; rotate if anyone leaves.
5. Review Sentry data scrubbing (PII sending is off by default — keep it off).
6. Sanctum updates `last_used_at` on every request; fine now, revisit at scale.
7. Add a Content-Security-Policy for the web app once third-party scripts (analytics) are decided.
