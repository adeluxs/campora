# Campora implementation status

Last updated: 2026-11-28

## Summary

| Area | State | Evidence |
|---|---|---|
| Laravel API (`services/api`) | Working MVP backend | 55 feature tests passing on PostgreSQL 16; manual smoke test via `php artisan serve` |
| Next.js web (`apps/web`) | Working client for feed, discover, campus, profiles, video pages, auth, verification, upload, events, challenges, studio | ESLint, `tsc`, `next build` pass; end-to-end flow exercised against the live API; screenshots reviewed (mobile + desktop, light + dark) |
| Flutter mobile (`apps/mobile`) | Welcome-screen shell only | Not built in this environment (no Flutter SDK, pub.dev unreachable) |
| Admin UI | Not started | Admin API exists and is tested |
| Video provider | Adapters for Cloudflare Stream and Mux, plus a local fake | Signature verification and payload parsing unit-tested; no live account connected |
| Deployment | None | — |

## What the API does today

- **Identity:** register (age gate, reserved names), login by email/phone/username, Google ID-token sign-in, email OTP, password reset, sessions per device, account deletion.
- **Student verification:** institutional-email OTP (email must match a configured student domain) or ID-card review. Evidence lives on a private disk, is served only through signed 5-minute URLs that also require the `verifications.review` permission, every access is audited, and files are purged 30 days after a decision. Matric numbers are stored only as HMACs. Verification expires after 365 days.
- **Video:** direct-to-provider uploads, signed + idempotent webhooks, processing lifecycle, automated moderation gate, scheduled publishing, hashtags and mentions, campus tagging restricted to verified students of that campus.
- **Feeds:** For You ranks by smoothed engagement quality × freshness (not raw views), boosts the viewer's campus and interests, caps 2 videos per creator per page, and excludes blocked/muted/suspended/not-interested content. Following, campus, hashtag and creator feeds are chronological. All use keyset cursors.
- **Social:** likes, comments with replies, bookmarks, shares, watch signals, follows, blocks, mutes, notifications.
- **Discovery & campus:** discover page, search with filters, campus pages, members-only opt-in student directory, Campus Radar events with approval, challenges with a published scoring formula.
- **Trust & safety:** reports with automatic high-priority escalation (pulls high-risk videos from distribution), moderation queue, removals, comment hiding, restrictions, suspensions (revokes tokens), appeals decided by a different moderator, creator-facing moderation decisions, audit log.
- **Admin:** overview metrics, users, roles (super admin only), verification queue, reports, video queue, appeals, universities, events, challenges, audit log.

## Important limitations

- **composer.lock is not committed.** This workspace could not reach Packagist, so dependencies were installed from GitHub sources. Run `composer update` once on a machine with normal internet access and commit the resulting lock file.
- **Flutter app not implemented** beyond the original shell.
- **Push notifications:** device tokens are stored, but no FCM sender is wired yet; notifications are in-app only.
- **Email:** OTP codes use Laravel Mail; configure an SMTP or transactional provider before launch (locally they go to the log).
- **Student email domains are empty by default.** An institution's general domain also covers staff, so add only confirmed student-only domains per campus via the admin API before enabling email verification there.
- **No load or low-bandwidth testing** yet; no staging environment; no legal/privacy review yet.
- Creator payments, brand campaigns, direct messages and live streaming are not built (later milestones in the blueprint).

## Completion rule

Only mark a feature complete after code exists, tests have been run, and the result has been verified. Do not infer completion from a mockup or documentation.
