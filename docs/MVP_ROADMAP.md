# Campora — MVP Roadmap and Delivery Checklist

Status key: [ ] Not started · [x] Completed and verified · [~] In progress / partially done

This roadmap is a delivery control document. Never mark a task complete without implementation evidence and test results. "Verified" below means: implemented, covered by the automated API test suite (`services/api/tests`, 55 tests against PostgreSQL 16) and, for web items, exercised end-to-end against a running API.

## Phase 0 — Repository and engineering foundation
- [x] Confirm runtime/toolchain versions — PHP 8.3, Laravel 12, PostgreSQL 16, Redis, Node 22, Next.js 15.
- [x] Bootstrap Laravel API.
- [ ] Bootstrap Flutter mobile app. *(only the welcome-screen shell exists; see "Not yet done")*
- [x] Bootstrap Next.js web app.
- [~] Next.js admin app. *(admin API complete; admin UI not built)*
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
- [~] Select and configure video provider. *(Cloudflare Stream and Mux adapters written and signature-tested; no live account connected yet)*
- [x] Provider adapter interface.
- [x] Authenticated direct-upload session endpoint with size, type, duration and daily limits.
- [x] Web client upload progress. *(retry is manual; resumable tus uploads not yet implemented)*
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
- [ ] Admin web UI.

## Phase 6 — Release readiness
- [~] Full automated test suite passes. *(API 55/55; web has lint/type/build checks but no automated UI tests)*
- [ ] Critical security review completed.
- [ ] Privacy and data-retention review completed (Nigeria Data Protection Act).
- [~] Accessibility and responsive checks. *(manual screenshot review at 390px and 1280px, light and dark)*
- [ ] Low-bandwidth and interrupted-upload tests.
- [ ] Staging deployment verified.
- [ ] Backups and restore procedure tested.
- [ ] Monitoring and alerting configured (Sentry, uptime).
- [ ] User-facing policies and support process prepared.
- [ ] Production release checklist approved.

## Pulled forward from post-MVP (API + web, verified)
- [x] Campus Radar: event submission, approval (campus-scoped), listings.
- [x] Challenges: eligibility rules, entries, transparent public scoring formula, campus standings, jury finalisation.
- [x] Creator studio analytics: views, unique viewers, engagement, completion, follower growth, top videos.
- [x] In-app notifications and push-token registration (FCM delivery not wired yet).

## Not yet done (next work, in suggested order)
1. Flutter app: feed, auth, upload, campus, profile — connect to the same API.
2. Admin web UI over the existing admin API.
3. Connect a real video provider account (Cloudflare Stream or Mux) and test on staging.
4. FCM push delivery channel; transactional email provider for OTP codes.
5. Resumable (tus) uploads for poor connections.
6. Staging deployment, backups, monitoring, legal/privacy review.
7. Creator economy (campaigns, ledger, Paystack payouts), direct messaging, live streaming — per the blueprint's later milestones.

## Definition of done for every phase

A phase is done only when:
1. Code is implemented and committed.
2. Relevant tests have actually run and passed.
3. API and setup documentation are updated.
4. Security and authorization are checked.
5. Known limitations are recorded.
6. A reviewer can reproduce the result.
