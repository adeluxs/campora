# Campora — MVP Roadmap and Delivery Checklist

Status key: [ ] Not started · [x] Completed and verified · [~] In progress

This roadmap is a delivery control document. Never mark a task complete without implementation evidence and test results.

## Phase 0 — Repository and engineering foundation
- [ ] Confirm runtime/toolchain versions and deployment targets.
- [ ] Bootstrap Laravel API.
- [ ] Bootstrap Flutter mobile app.
- [ ] Bootstrap Next.js web app.
- [ ] Bootstrap Next.js admin app or admin area with strict role separation.
- [ ] Configure PostgreSQL and Redis.
- [ ] Add environment examples and secret-handling guidance.
- [ ] Add linting, formatting and CI checks.
- [ ] Add health endpoints and structured logging.
- [ ] Document local development and architecture decisions.

## Phase 1 — Identity and campus foundation
- [ ] Registration, login, logout and password reset.
- [ ] Email verification.
- [ ] Profile creation and editing.
- [ ] Role and permission policies.
- [ ] University/campus schema, API and seed data.
- [ ] Student verification submission and private evidence storage.
- [ ] Admin review, decisions, resubmission and audit trail.
- [ ] Automated tests for identity and verification.

## Phase 2 — Video infrastructure
- [ ] Select and configure video provider.
- [ ] Provider adapter interface.
- [ ] Authenticated direct-upload session endpoint.
- [ ] Client upload progress and retry UX.
- [ ] Signed, idempotent provider webhooks.
- [ ] Processing-state lifecycle.
- [ ] Video metadata, categories, hashtags and campus association.
- [ ] Moderation eligibility before publication.
- [ ] Integration tests for upload and webhook lifecycle.

## Phase 3 — Social experience
- [ ] For You and Following feeds.
- [ ] Efficient cursor pagination.
- [ ] Vertical video playback.
- [ ] Likes and unlikes.
- [ ] Comments and authorized deletion.
- [ ] Follows and unfollows.
- [ ] Bookmarks.
- [ ] Shareable video links.
- [ ] Report content.
- [ ] End-to-end core user journey.

## Phase 4 — Discovery and campus
- [ ] Search users, creators, videos and universities.
- [ ] Trending and category discovery.
- [ ] Creator profiles.
- [ ] University pages and campus feed.
- [ ] Campus-specific publishing authorization.
- [ ] Discovery tests and performance checks.

## Phase 5 — Administration and trust
- [ ] Admin dashboard overview.
- [ ] User and university management.
- [ ] Verification review queue.
- [ ] Reports queue and moderation actions.
- [ ] Account restrictions and restoration.
- [ ] Audit log viewer.
- [ ] Basic platform metrics.
- [ ] Authorization and abuse-case tests.

## Phase 6 — Release readiness
- [ ] Full automated test suite passes.
- [ ] Critical security review completed.
- [ ] Privacy and data-retention review completed.
- [ ] Accessibility and responsive checks.
- [ ] Low-bandwidth and interrupted-upload tests.
- [ ] Staging deployment verified.
- [ ] Backups and restore procedure tested.
- [ ] Monitoring and alerting configured.
- [ ] User-facing policies and support process prepared.
- [ ] Production release checklist approved.

## Definition of done for every phase

A phase is done only when:
1. Code is implemented and committed.
2. Relevant tests have actually run and passed.
3. API and setup documentation are updated.
4. Security and authorization are checked.
5. Known limitations are recorded.
6. A reviewer can reproduce the result.

## Post-MVP — separate roadmap

1. Creator economy: creator analytics, monetization eligibility, earnings ledger and payouts.
2. Campus engagement: challenges, competitions, voting, leaderboards and ambassador program.
3. Brand marketplace: brand accounts, campaigns, creator applications, deliverables and campaign reporting.
4. Events and Campus Radar: event discovery, calendars, promotion and attendance.
5. Live and real-time: live streaming, chat and gifts, subject to moderation and cost controls.
6. Advanced discovery: richer personalization and recommendation evaluation.
7. Monetization: ads, paid promotion, subscriptions and payment reconciliation.
8. Scale and Africa expansion: localization, regional university catalogs, currencies, compliance and infrastructure capacity.
