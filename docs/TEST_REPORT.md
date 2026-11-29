# Test report — 28 November 2026

## Automated suites (run on every push by GitHub Actions)

| Suite | Result |
|---|---|
| API (Laravel 12, PostgreSQL 16): feature + unit tests | **64 passed** — auth, verification, video lifecycle, webhooks, push, tus resume, feeds, interactions, moderation, campus, challenges, privacy, security primitives |
| Web (Next.js 15): ESLint, TypeScript, production build | passing |
| Mobile (Flutter): `flutter analyze`, `flutter test`, debug APK build | passing on GitHub Actions (see the *Mobile* workflow; the APK is attached to each run as an artifact) |

## Slow and interrupted connections (browser, end to end)

Setup: web app + API locally, Chrome via Playwright, network throttled to ~1.6 Mbps up / 300 ms latency (3G-like),
16 MB video, resumable (tus) upload in 5 MB chunks.

| Step | Result |
|---|---|
| Upload starts on a slow connection | progress shown; reached 30% |
| Connection dropped (browser set offline) for 8 s | upload pauses at 33% with “paused — will continue from 33%” |
| Connection restored | upload **resumed from 33%** (not from zero), finished, details form shown |
| Publish | video reached `published` |
| Page refresh mid-upload | same file resumes using the saved upload URL (logic covered; manual check recommended on device) |

The Flutter app uses the same tus protocol with retries and exponential backoff, and keeps the upload URL across app
restarts. The API test `test_fake_tus_upload_resumes_after_interruption_and_publishes` covers stale-offset handling
(HTTP 409 → HEAD → resume).

**Still to do on real devices:** install the APK on a low-end Android phone on MTN/Airtel/Glo data and repeat: upload,
toggle airplane mode, resume; scroll the feed on a weak signal and note start-up time.

## Load test

Setup: production mode (`APP_ENV=production`, config/route caches, OPcache), Nginx + PHP-FPM (20 workers),
PostgreSQL 16, Redis, all on **one 2-vCPU / 7 GB machine that was also running the load generator**. Data: 3,021 users,
20,049 published videos, 29,991 follows. Each request came from a different simulated client IP.

Traffic mix: 40% anonymous For You, 25% signed-in For You, 10% Discover, 10% campus page, 15% view tracking (writes).

| Run | Throughput | p50 | p90 | p99 | Errors |
|---|---|---|---|---|---|
| Before tuning, 20 connections | 27 req/s | 737 ms | 920 ms | 1,086 ms | 0 |
| After tuning, 20 connections | 42 req/s | 409 ms | 881 ms | 1,188 ms | 0 |
| After tuning, 50 connections | 43 req/s | 1,064 ms | 1,645 ms | 2,021 ms | 0 |
| Anonymous For You only (cached), 20 connections | ~122 req/s | 162 ms | — | 256 ms | 0 |

Tuning applied: signed-in For You now personalises a bounded, index-backed candidate set (query 37 ms → 14 ms);
anonymous feed, Discover and campus pages are cached for 60 seconds.

**Reading the numbers:** the ceiling here is CPU (Laravel's per-request cost on 2 cores shared with Postgres and the load
generator), not slow queries — single requests take 50–90 ms. A typical active user makes roughly one request every
10–15 seconds while swiping, so ~40 req/s corresponds to roughly 400–600 people actively using the app at the same
moment. That is comfortable for a two-campus pilot.

**Capacity plan:** launch on 4 vCPU / 8 GB (roughly doubles throughput); next steps when needed are moving PostgreSQL to
its own server, then Laravel Octane, then read replicas. Video delivery itself is served by Cloudflare's CDN and does not
touch these servers.

## Self-hosted video (VIDEO_PROVIDER=local)

| Check | Result |
|---|---|
| Browser upload of a 19 MB, 20 s 720×1280 video to our own API (tus, 5 MB chunks) → ffmpeg conversion → publish → playback in the feed | **Plays** at 720×1280 via hls.js (verified `readyState=4`, advancing playback) |
| Resume protocol: stale offset → 409, oversize chunk → 413, unknown token → 404, disk-full guard → 507 | automated tests |
| Too-short and non-video files | marked failed with a clear reason |
| Conversion speed, 60 s 1080×1920 at 8 Mbps (synthetic test pattern) on 2 vCPU | **23.6 s**; output 4.5 MB (360p) + 11.8 MB (720p) |

Real phone footage compresses differently from a test pattern; expect the same order of magnitude.
