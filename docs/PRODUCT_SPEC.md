# Campora — MVP Product Specification

## 1. Vision

Campora is the social home of campus culture, student creativity and emerging African creators. It is not an education-only product and should not be a generic TikTok clone.

**Positioning:** Where campus comes alive.

## 2. Market and access model

- Initial market: Nigeria.
- Expansion ambition: Africa.
- Anyone may create an account and watch public content.
- Verified university students receive campus-specific privileges.
- Independent creators can publish and grow without student verification.
- Brands and businesses are future platform participants; the full brand marketplace is post-MVP.

## 3. User roles

### General user
Register, browse public videos, follow creators, like, comment, bookmark, share, search, manage profile and report content.

### Verified student
All general-user capabilities plus verified university affiliation, campus participation and access to student-only features when enabled.

### Independent creator
A creator profile and publishing capabilities without a university affiliation claim. Never display a student verification badge unless the verification process has approved it.

### Moderator / administrator
Review verification applications, manage university records, handle reports, restrict content and accounts, and inspect audit history. Enforce all permissions server-side.

## 4. MVP modules

1. Authentication: registration, login, email verification, password reset, profile, settings and account deletion request.
2. University directory: institution, state, location, campus and active status.
3. Student verification: application, evidence submission, pending/approved/rejected/needs-information states, private evidence storage, reviewer decisions and audit trail.
4. Video publishing: secure direct upload to a dedicated video provider, processing webhooks, captions, categories, hashtags, campus association, visibility and moderation states.
5. Video feeds: For You and Following, vertical playback, pagination, likes, comments, follows, bookmarks, shares and reports.
6. Discovery: creators, videos, categories, hashtags and universities.
7. Campus pages: institution information, campus feed and creators affiliated with the institution.
8. Notifications: in-app notifications for follows, likes, comments, verification decisions and platform notices.
9. Administration: users, universities, verification review, video reports, moderation actions, categories and basic metrics.
10. Analytics: registrations, active users, verified students, creators, uploads, published videos, qualified views, engagement and reports.

## 5. Mobile navigation

Five primary destinations:
- Home
- Discover
- Create
- Campus
- Profile

Home contains For You and Following. Create guides users through selection, preview, caption, category, hashtags, campus selection, visibility and upload/publishing status.

## 6. Content categories

Entertainment, Comedy, Education, Fashion, Lifestyle, Music, Dance, Sports, Campus News, Business, Relationships and Other.

## 7. Feed and recommendation v1

Use an explainable baseline: recency, followed creators, category interests, engagement signals, campus relevance and moderation eligibility. Exclude deleted, blocked, pending-moderation and otherwise restricted content. Do not claim advanced AI personalization in the MVP.

## 8. Video lifecycle

Suggested states:
- draft
- upload_pending
- uploaded
- processing
- ready_for_review
- published
- rejected
- failed
- removed

Only successfully processed and eligible videos can be published. Verify provider webhook signatures, make webhook processing idempotent, and keep provider-specific logic behind an adapter.

## 9. Student verification lifecycle

Suggested states:
- not_submitted
- pending
- approved
- rejected
- requires_information

Evidence is private and accessible only to authorized reviewers. Record reviewer, timestamp, decision and reason. Provide resubmission/appeal handling. Never expose student ID documents on public profiles or APIs.

## 10. MVP exclusions

Do not delay MVP for:
- Live streaming.
- Gifts or creator payouts.
- Guaranteed per-view earnings.
- Brand campaign marketplace.
- Advanced AI recommendation models.
- Campus group messaging.
- Complex event ticketing.
- Multi-country currencies and localization.

Design extension points where sensible, but do not build these features in the MVP.

## 11. Acceptance criteria

A user can register, log in, edit a profile, apply for verification, upload and publish an eligible video, view public videos, like/comment/follow/bookmark/share, search creators/videos/universities, discover campus pages, receive notifications and report content.

An administrator can review verification applications, manage users and universities, review reports, take moderation actions and inspect audit records.

All critical flows must use real backend services and persistent data. No fake authentication, hardcoded production data, simulated upload success or inert controls.

## 12. Product quality

Mobile-first, fast on variable Nigerian mobile networks, data-conscious, accessible, responsive and visually distinctive. Do not copy another social platform's interface. Provide useful loading, empty, success and error states.
