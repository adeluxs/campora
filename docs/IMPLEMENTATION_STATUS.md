# Campora implementation status

Last updated: 2026-11-28

## Summary

| Area | State | Evidence |
|---|---|---|
| Laravel API (`services/api`) | MVP complete | 64 tests passing on PostgreSQL 16 (CI); load-tested (see TEST_REPORT.md) |
| Next.js web (`apps/web`) | Feed, discover, campus, profiles, video pages, auth, verification, resumable upload, events, challenges, studio, **admin area**, legal pages | lint + typecheck + build in CI; end-to-end browser runs incl. admin approval and interrupted upload |
| Flutter mobile (`apps/mobile`) | Full app: feed, auth, verification, resumable upload, discover, campus, Campus Radar, challenges, profiles, notifications, studio + appeals, settings, push | `flutter analyze`, tests and debug APK build pass on GitHub Actions. Not yet exercised on a physical device |
| Admin UI | Overview, verifications (evidence viewer), reports, flagged videos, appeals, users & roles, universities & student domains, events, challenges, audit log | Browser-tested |
| Push notifications | FCM HTTP v1 sender, per-user preferences, dead-token pruning; app registers devices | Unit-tested with mocked Google endpoints; needs a Firebase project to go live |
| Resumable uploads | tus in API (self-hosted and Cloudflare), web and mobile | Tested with throttled + interrupted connection in the browser |
| Email | Brevo SMTP configuration, queued OTP emails, `campora:mail-test` | Needs Brevo account |
| Video storage | **Self-hosted by default**: resumable uploads to our server, ffmpeg conversion to 360p/720p HLS + thumbnail, served by Nginx. Cloudflare Stream and Mux remain available by setting `VIDEO_PROVIDER` | Browser-tested end to end; real ffmpeg conversion in CI tests |
| Deployment | Vultr provisioning, zero-downtime deploy, encrypted backups + restore test, Sentry, uptime guide | Backup/restore scripts tested locally against PostgreSQL; provisioning not yet run on a real server |
| Reviews | Security review (7 issues fixed), NDPA privacy review | SECURITY_REVIEW.md, PRIVACY_REVIEW_NDPA.md |
| Policies | Community Guidelines, Terms, Privacy Policy, Help & Support pages | Draft — needs lawyer review and company details |

## Needs you (accounts and decisions)

Follow **SETUP_GUIDE.md**: Vultr server + DNS, Brevo, Firebase, Sentry, uptime monitor, off-server
backup bucket, student email domains per campus, Google client IDs (optional), legal review, Android release keystore.

## Known limitations

- `composer.lock` pins every version but was resolved from GitHub sources (Packagist was unreachable from the build
  workspace). Installs work everywhere; optionally run `composer update --lock` once on your machine to add dist
  archives for faster installs.
- Flutter targets the current stable SDK; `package:flutter/material.dart` shows a deprecation notice in favour of
  `material_ui` on the newest Flutter. Kept deliberately so the app also builds on slightly older Flutter installs.
- Google sign-in buttons are not in the apps yet (API endpoint exists).
- Staff 2-factor authentication, data export self-service, direct messages, creator payments, brand campaigns and live
  streaming are not built (see roadmap).
- Default minimum age is 18 (NDPA child-consent rule).
