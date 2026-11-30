# Campora — Technical Architecture

## 1. System overview

Use a modular monolith for the API initially. Keep clear domain boundaries without introducing microservices prematurely.

- Flutter: Android and iOS client.
- Next.js: public web, shareable video/profile pages and authenticated web experience.
- Next.js admin: restricted moderation and operations interface.
- Laravel: versioned REST API under /api/v1.
- PostgreSQL: source of truth.
- Redis: cache, queues, rate limiting and ephemeral coordination.
- Video provider: Cloudflare Stream or Mux, selected after account, pricing, regional playback and webhook review.
- Object storage: private documents and non-video assets; use signed access where needed.
- FCM: push notifications.

## 2. Proposed repository layout

```
apps/
  mobile/
  web/
  admin/
services/
  api/
docs/
infra/
```

Keep shared API contracts and generated clients documented. Avoid coupling frontend code to internal database structures.

## 3. Backend modules

- Identity and access
- Profiles
- Universities and campuses
- Student verification
- Video catalog and publishing
- Video provider integration
- Feed and discovery
- Social graph
- Comments and reactions
- Notifications
- Reporting and moderation
- Administration and audit
- Analytics events

Authorization is enforced by a `permission:` middleware backed by roles/permissions tables plus ownership checks in services. Validation happens in controllers (`$request->validate`) and business rules in service classes (`app/Services`), which throw `DomainError` with stable error codes. API Resources define response contracts. Video providers sit behind `App\Services\Video\VideoProvider`.

## 4. API conventions

- Prefix: /api/v1.
- JSON responses with consistent error structure.
- Cursor pagination for feeds and large collections.
- Validate all inputs server-side.
- Apply rate limits to authentication, comments, reactions, uploads and reporting.
- Document endpoints with OpenAPI.
- Use authenticated, scoped access tokens suitable for mobile and web clients.

## 5. Video upload architecture

1. Authenticated client requests an upload session from Laravel.
2. Laravel checks account status, permissions, file metadata and upload limits.
3. Laravel creates a provider upload session and returns a short-lived direct-upload URL.
4. Client uploads directly to the video provider.
5. Provider sends a signed webhook.
6. Laravel verifies signature, deduplicates event and updates processing state.
7. On successful processing, the video enters the moderation/publishing workflow.
8. Playback uses provider playback identifiers or secure URLs according to visibility and provider capabilities.

Never proxy large video files through ordinary Laravel requests. Never trust a client-supplied processing-complete status.

## 6. Data model families

Identity: users, profiles, roles, permissions, user_settings.

Campus: universities, campuses, departments (optional), student_verification_applications, verification_documents, verification_reviews.

Video: videos, video_assets, categories, hashtags, video_hashtags, upload_sessions, provider_webhook_events.

Social: follows, likes, comments, comment_replies (if included), bookmarks, shares, notifications.

Safety: content_reports, moderation_actions, account_restrictions, appeals, audit_logs.

Operations: jobs/queue metadata, feature_flags, analytics_events.

Use foreign keys, unique constraints, appropriate indexes and transactions. Store timestamps consistently in UTC and present them in the user's local timezone.

## 7. Security boundaries

- Never expose private verification documents.
- Enforce authorization in Laravel, not only in client UI.
- Verify signed provider webhooks.
- Use private storage and expiring URLs for sensitive evidence.
- Store secrets in environment/secret management, never in Git.
- Apply rate limiting, safe validation and audit logging.
- Define retention and deletion policies for personal data.
- Conduct privacy and legal review against the Nigeria Data Protection Act and other applicable laws before public launch.

## 8. Reliability and performance

- Cursor pagination for feeds.
- Eager-load relationships and inspect query plans.
- Cache stable university/category data.
- Queue notifications and non-critical processing.
- Use idempotent webhook and background-job handling.
- Use retry policies with dead-letter/failed-job visibility.
- Add structured logs, error monitoring and health checks.
- Optimize thumbnails and images; video delivery belongs to the video provider.

## 9. Environment configuration

Provide separate local, test, staging and production configuration. Commit only sanitized .env.example files. Required credentials must be documented by name and purpose, not copied into source control.

## 10. Deployment topology

Keep deployment provider-neutral until hosting choices are confirmed. The API requires PHP/Laravel runtime, PostgreSQL, Redis, queue workers and scheduler. Web/admin require Node.js-compatible hosting. Mobile builds use automated Android/iOS pipelines. Staging must be validated before production.
