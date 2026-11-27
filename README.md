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
  mobile/       # Flutter application
  web/          # Next.js public and authenticated web application
  admin/        # Next.js administration experience
services/
  api/          # Laravel API
docs/
  PRODUCT_SPEC.md
  ARCHITECTURE.md
  MVP_ROADMAP.md
  SECURITY.md
```

The application directories will be introduced as their respective implementation phases begin. This repository is being bootstrapped from an empty initial state.

## Getting started

See [the architecture](docs/ARCHITECTURE.md), [product specification](docs/PRODUCT_SPEC.md), and [MVP roadmap](docs/MVP_ROADMAP.md) before implementation.

Do not commit secrets. Copy environment examples to local environment files and supply credentials through a secure secret manager.

## Project status

**Foundation documentation initialized. Application implementation has not yet been completed.** See the roadmap for phase status and acceptance criteria.
