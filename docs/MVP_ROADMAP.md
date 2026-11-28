# Campora — MVP Roadmap and Delivery Checklist

Status key: [ ] Not started · [x] Completed and verified · [~] In progress / partially done

This roadmap is a delivery control document. Never mark a task complete without implementation evidence and test results. "Verified" below means: implemented, covered by the automated API test suite (`services/api/tests`, 55 tests against PostgreSQL 16) and, for web items, exercised end-to-end against a running API.

## Phase 0 — Repository and engineering foundation
- [x] Confirm runtime/toolchain versions — PHP 8.3, Laravel 12, PostgreSQL 16, Redis, Node 22, Next.js 15.
- [x] Bootstrap Laravel API.
- [x] Flutter mobile app (analyze/test/APK build in CI).
- [x] Bootstrap Next.js web app.
- [x] Admin web area (inside the Next.js app).
- [x] Configure PostgreSQL and Redis (Redis for cache/queue in non-test environments).
- [x] Environment examples and secret-handling guidance.
- [x] Linting, formatting and CI checks (`.github/workflows/ci.yml`: Pint + tests; ESLint + typecheck + build).
- [x] Health endpoint (`GET /api/v1/health` with database check).
- [x] Local development and architecture docs.

## Phase 1 — Identity and campus foundation
- [x] Registration, login (email/phone/username), logout, password reset, change password.
- [x] Email verification by one-time code (hashed, expiring, attempt-limited).
- [x] Google sign-in (ID-token verification; needs `GOOGLE_CLIENT_IDS`).
- [x] Profile creation and editing; settings; device sessions; account deletion (anonymise + soft delete).
- [x] Role and permission policies (5 roles, 11 permissions, campus-scoped ambassador role).
- [x] University schema, API and seed data (6 launch candidates).
- [x] Student verification: institutional-email OTP or ID-card evidence in private storage.
- [x] Reviewer decisions, resubmission, expiry, evidence retention purge, full history and audit trail.
- [x] Automated tests for identity and verification.

## Phase 2 — Video infrastructure
- [~] Video provider: Cloudflare Stream chosen and integrated (tus + webhooks + setup command). *Account not created yet.*
- [x] Provider adapter interface.
- [x] Authenticated direct-upload session endpoint with size, type, duration and daily limits.
- [x] Resumable (tus) uploads with progress, pause/resume and auto-resume in web and mobile.
- [x] Signed, timestamp-checked, idempotent provider webhooks.
- [x] Processing-state lifecycle (awaiting_upload → processing → ready → published / failed / removed).
- [x] Video metadata, categories, hashtags, mentions and campus association.
- [x] Automated moderation gate before publication (flag terms, manual-review switch, risky new accounts).
- [x] Integration tests for upload and webhook lifecycle.

## Phase 3 — Social experience
- [x] For You and Following feeds.
- [x] Keyset cursor pagination (tamper-evident cursors).
- [x] Vertical video playback (web: HLS via native or hls.js, autoplay on visibility).
- [x] Likes and unlikes (idempotent, consistent counters).
- [x] Comments, one-level replies and authorised deletion.
- [x] Follows, blocks and mutes.
- [x] Bookmarks.
- [x] Shareable video links with Open Graph metadata; WhatsApp share fallback.
- [x] Report content (video, comment, user).
- [x] End-to-end core user journey (signup → verify → upload → publish → like) through the web proxy.

## Phase 4 — Discovery and campus
- [x] Search users, videos, hashtags, universities and events with filters.
- [x] Trending, hashtags, new/popular creators and category discovery.
- [x] Creator profiles.
- [x] University pages and campus feed; opt-in, members-only campus directory.
- [x] Campus-specific publishing authorization (only verified students tag their own campus).
- [~] Discovery tests and performance checks. *(functional tests done; no load testing yet)*

## Phase 5 — Administration and trust
- [x] Admin overview metrics API.
- [x] User and university management API.
- [x] Verification review queue with signed, expiring, audited evidence links.
- [x] Reports queue and moderation actions (dismiss, remove, hide comment, restrict, suspend).
- [x] Account restrictions and restoration; staff protected from non-super-admins.
- [x] Appeals with a different-moderator rule.
- [x] Audit log API.
- [x] Authorization and abuse-case tests.
- [x] Admin web UI.

## Phase 6 — Release readiness
- [x] Full automated suites pass in CI (API 64, web lint/type/build, Flutter analyze/test/build).
- [x] Internal security review completed, 7 issues fixed (docs/SECURITY_REVIEW.md). [ ] Independent pen test.
- [x] NDPA privacy review + retention jobs (docs/PRIVACY_REVIEW_NDPA.md). [ ] Lawyer/DPCO sign-off, NDPC registration decision, DPIA.
- [~] Accessibility and responsive checks. *(manual screenshot review at 390px and 1280px, light and dark)*
- [x] Throttled + interrupted upload test in browser; load test (docs/TEST_REPORT.md). [ ] Repeat on real phones on Nigerian networks.
- [~] Staging deployment: scripts ready (deploy/vultr). [ ] Run on the Vultr server.
- [x] Encrypted backup + automated restore test (tested locally). [ ] Enable on server + off-server copy.
- [~] Sentry integrated; uptime guide written. [ ] Accounts + DSN.
- [x] Guidelines, Terms, Privacy Policy, Help pages drafted. [ ] Legal review + company details.
- [ ] Production release checklist approved.

## Pulled forward from post-MVP (API + web, verified)
- [x] Campus Radar: event submission, approval (campus-scoped), listings.
- [x] Challenges: eligibility rules, entries, transparent public scoring formula, campus standings, jury finalisation.
- [x] Creator studio analytics: views, unique viewers, engagement, completion, follower growth, top videos.
- [x] In-app notifications and FCM push delivery.

## Not yet done (next work, in suggested order)
1. Account setup and staging deployment — follow docs/SETUP_GUIDE.md.
2. Test the APK on real low-end Android phones on Nigerian mobile networks; then iOS build on a Mac.
3. Legal review of policies, DPO/DPIA/NDPC decisions.
4. Staff 2-factor authentication; Google sign-in buttons in the apps; self-service data export.
5. Creator economy (campaigns, ledger, Paystack payouts), direct messaging, live streaming — per the blueprint's later milestones.

## Definition of done for every phase

A phase is done only when:
1. Code is implemented and committed.
2. Relevant tests have actually run and passed.
3. API and setup documentation are updated.
4. Security and authorization are checked.
5. Known limitations are recorded.
6. A reviewer can reproduce the result.
