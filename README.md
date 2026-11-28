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
  web/          # Next.js web app (feed, discover, campus, profiles, upload, verification, events, challenges, studio)
  mobile/       # Flutter app (welcome-screen shell only so far)
services/
  api/          # Laravel 12 API (/api/v1) — the system of record
docs/
  PRODUCT_SPEC.md · ARCHITECTURE.md · API.md · DEPLOYMENT.md · SECURITY.md
  MVP_ROADMAP.md · IMPLEMENTATION_STATUS.md
```

## Getting started

See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for local setup (about five commands per app), scheduled jobs and hosting options, and [docs/API.md](docs/API.md) for the endpoint reference.

Do not commit secrets. Copy environment examples to local environment files and supply credentials through a secure secret manager.

## Project status

The Laravel API and the Next.js web app implement the MVP core: accounts, student verification, direct video uploads with signed webhooks, ranked feeds, social interactions, discovery, campus pages, Campus Radar events, challenges, creator analytics and a role-based moderation/admin API, with 55 automated API tests on PostgreSQL. The Flutter app, admin UI, live video-provider account, push delivery and deployment are next. See [docs/IMPLEMENTATION_STATUS.md](docs/IMPLEMENTATION_STATUS.md) for details and known limitations.
