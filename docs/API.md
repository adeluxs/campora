# Campora API v1 — endpoint reference

Base URL: `/api/v1`. JSON only. Authenticate with `Authorization: Bearer <token>` (Laravel Sanctum, 60-day tokens, one per device).

**Envelope.** Success: `{ "success": true, "data": …, "meta": { "next_cursor": … } }`.
Error: `{ "success": false, "error": { "code": "snake_case_code", "message": "Human readable", "fields": { … } } }`.
Clients should branch on `error.code`, not on the message.

**Pagination.** Feeds, comments and follower lists use opaque `cursor` values from `meta.next_cursor`. Admin lists use `?page=`.

**Optional auth.** Public endpoints accept a token and personalise the response (viewer state, blocks, campus boost) when one is sent.

## Auth & account
| Method | Path | Notes |
|---|---|---|
| POST | `/auth/register` | name, username, email or phone, password, date_of_birth → token. Sends email OTP. |
| POST | `/auth/login` | login (email/phone/username), password |
| POST | `/auth/google` | id_token (+ date_of_birth for new accounts) |
| POST | `/auth/password/forgot` · `/auth/password/reset` | OTP-based reset; revokes all tokens |
| GET | `/auth/me` | Private account view incl. roles/permissions, `can_publish` |
| POST | `/auth/logout` · `/auth/email/verify` · `/auth/email/resend` · `/auth/password/change` | |
| GET / DELETE | `/auth/sessions` · `/auth/sessions/{id}` | Device sessions |
| DELETE | `/me` | Account deletion (password + `confirm`) |
| PATCH | `/me/profile` · `/me/settings` | |
| POST | `/me/creator` | Viewer → independent creator |
| GET | `/me/videos` · `/me/bookmarks` · `/me/studio?days=7\|28\|90` · `/me/moderation-decisions` · `/me/events` | |

## Student verification
| Method | Path | Notes |
|---|---|---|
| GET | `/verifications` | Own applications |
| POST | `/verifications` | multipart: university_id, method=`institutional_email` (institutional_email) or `id_card` (document) |
| POST | `/verifications/{id}/confirm-email` | code |
| POST | `/verifications/{id}/resubmit` | document (after `needs_resubmission`) |
| POST | `/verifications/{id}/cancel` | |

## Videos
| Method | Path | Notes |
|---|---|---|
| POST | `/videos/upload-sessions` | file_name, mime_type (mp4/mov), size_bytes, duration_seconds, `resumable: true` → `{ video_id, upload: { url, method, protocol } }`. Upload **directly** to `url`: with `protocol: "tus"` use HEAD/PATCH (tus 1.0, 5 MiB chunks) so uploads resume after a dropped connection; otherwise a single PUT/POST. |
| POST | `/videos/{id}/uploaded` | Client signal that upload finished (state → processing) |
| PATCH | `/videos/{id}` | caption, category_id, university_id, hashtags[], visibility, comment_permission, sound_*, location_label, scheduled_for |
| POST | `/videos/{id}/publish` | Publishes when processing + moderation allow |
| GET / DELETE | `/videos/{id}` | |
| HEAD / PATCH | `/uploads/{token}` | Self-hosted video uploads (tus 1.0). The token in the URL is the per-upload capability returned by `upload-sessions`; no bearer token needed. |
| POST | `/webhooks/video/{cloudflare\|mux\|fake}` | Provider webhooks; signature + timestamp verified, deduplicated |

## Feeds, discovery, campus
| Method | Path |
|---|---|
| GET | `/feed/for-you` · `/feed/following` |
| GET | `/discover` · `/categories` · `/search?q=&type=&university=&category=&state=` · `/hashtags/{tag}` |
| GET | `/universities` · `/universities/{slug}` · `/universities/{slug}/feed` · `/universities/{slug}/directory` (verified members) |
| GET | `/users/{username}` · `/users/{username}/videos` · `/followers` · `/following` |
| GET / POST | `/events` · `/events/{id}` |
| GET | `/challenges` · `/challenges/{slug}` (leaderboard + formula + campus standings) |
| POST | `/challenges/{slug}/entries` (video_id) |

## Interactions & safety
| Method | Path |
|---|---|
| PUT / DELETE | `/videos/{id}/like` · `/videos/{id}/bookmark` · `/users/{username}/follow` · `/block` · `/mute` |
| POST | `/videos/{id}/share` (channel) · `/videos/{id}/views` (watch_ms, replays, device_id) · `/videos/{id}/not-interested` |
| GET / POST | `/videos/{id}/comments` (body, parent_id) · DELETE `/comments/{id}` |
| POST | `/reports` (type video\|comment\|user, id, reason, details) · `/appeals/{moderationActionId}` (message) |
| GET / POST | `/notifications` · `/notifications/read` · `/devices` (push token) |

## Admin (`/admin/*`, permission-gated)
| Permission | Endpoints |
|---|---|
| `admin.access` | `GET /admin/overview` |
| `users.manage` | `GET /admin/users`, `GET /admin/users/{id}`, `POST …/restrict` (reason, days), `…/suspend`, `…/restore`, `…/creator-verification` |
| `roles.manage` | `PUT /admin/users/{id}/roles` |
| `verifications.review` | `GET /admin/verifications`, `GET /admin/verifications/{id}` (signed evidence URLs), `POST …/decision` (approved\|rejected\|needs_resubmission, reason) |
| `reports.manage` | `GET /admin/reports`, `POST /admin/reports/{id}/resolve` (dismiss\|remove_content\|restrict_user\|suspend_user) |
| `videos.moderate` | `GET /admin/videos?moderation_status=flagged`, `POST /admin/videos/{id}/approve`, `…/remove` |
| `appeals.review` | `GET /admin/appeals`, `POST /admin/appeals/{id}/decision` (upheld\|overturned) |
| `universities.manage` | `GET /admin/universities` (incl. inactive + student email domains), `POST /admin/universities`, `PATCH /admin/universities/{slug}` |
| `events.manage` | `GET /admin/events`, `POST /admin/events/{id}/decision` |
| `challenges.manage` | `GET/POST /admin/challenges`, `PATCH /admin/challenges/{slug}`, `POST …/finalize` |
| `audit.view` | `GET /admin/audit-logs` |

Roles: `super_admin` (everything), `admin`, `moderator`, `verification_reviewer`, `campus_ambassador` (events, optionally scoped to one university).

## Rate limits (per user, or per IP when anonymous)
auth 10/min (+5/min per login identifier) · OTP 6/min · verification 10/h · uploads 30/h · interactions 120/min · comments 10/min & 500/day · reports 30/h · search 40/min · general 120–240/min.
