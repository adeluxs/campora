# Campora

**Where campus comes alive.**

Campora is a Nigeria-first campus social and creator network. Anyone can discover public content; verified university students unlock campus-specific participation and student privileges. Independent creators can build audiences without claiming student status.

## Product direction

- Campus culture, short-form video and creator discovery.
- University communities and campus pages.
- Open public viewing with additional verified-student privileges.
- Nigeria first, designed for future African expansion.

## Planned architecture

| Layer | Technology |
|---|---|
| Mobile | Flutter (Android and iOS) |
| Web | Next.js |
| API | Laravel, versioned REST API |
| Database | PostgreSQL |
| Cache and queues | Redis |
| Video | Cloudflare Stream or Mux behind a provider abstraction |
| Push notifications | Firebase Cloud Messaging |
| Payments (later phase) | Paystack |

## Repository structure

```
apps/
  web/          # Next.js: public site, admin area (/admin), legal pages
  mobile/       # Flutter app (Android + iOS), built and analysed in CI
services/
  api/          # Laravel 12 API (/api/v1) — the system of record
deploy/
  vultr/        # provisioning, deploy, backup and restore scripts, Nginx/Supervisor configs
docs/
  SETUP_GUIDE.md      ← start here to launch (accounts + server, step by step)
  API.md · ARCHITECTURE.md · DEPLOYMENT.md · PRODUCT_SPEC.md
  SECURITY_REVIEW.md · PRIVACY_REVIEW_NDPA.md · TEST_REPORT.md
  MVP_ROADMAP.md · IMPLEMENTATION_STATUS.md
```

## Getting started

Local development: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). Launching: [docs/SETUP_GUIDE.md](docs/SETUP_GUIDE.md).

Do not commit secrets. Environment files live outside git (`/var/www/campora/shared/*.env` on the server).

## Project status

API, web app (with admin area) and Flutter app implement the MVP: accounts, student verification, resumable direct
video uploads with signed webhooks, ranked feeds, social features, discovery, campus pages, Campus Radar, challenges,
creator analytics, moderation with appeals, push notifications, and NDPA-aligned retention. What remains is account
setup, a staging deployment, device testing and legal review — see [docs/IMPLEMENTATION_STATUS.md](docs/IMPLEMENTATION_STATUS.md).
