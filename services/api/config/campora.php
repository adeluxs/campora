<?php

return [
    // Minimum age to register. 18 by default: under the NDPA 2023 anyone under 18 is a child whose data needs
    // verified parental consent (s.31). Lower this only after building a parental-consent flow and taking legal advice.
    'min_age' => (int) env('CAMPORA_MIN_AGE', 18),

    'verification' => [
        // How long an approved student verification lasts before revalidation is required.
        'validity_days' => (int) env('CAMPORA_VERIFICATION_VALIDITY_DAYS', 365),
        // Evidence documents are deleted this many days after a decision.
        'evidence_retention_days' => (int) env('CAMPORA_EVIDENCE_RETENTION_DAYS', 30),
        'evidence_disk' => env('CAMPORA_EVIDENCE_DISK', 'private'),
        'evidence_url_ttl_minutes' => 5,
        'max_document_kb' => 5120,
    ],

    'otp' => [
        'ttl_minutes' => 10,
        'max_attempts' => 5,
    ],

    'video' => [
        'min_duration_seconds' => 15,
        'max_duration_seconds' => (int) env('CAMPORA_MAX_VIDEO_SECONDS', 180),
        'max_upload_mb' => (int) env('CAMPORA_MAX_UPLOAD_MB', 300),
        'allowed_mime_types' => ['video/mp4', 'video/quicktime'],
        'daily_upload_limit' => (int) env('CAMPORA_DAILY_UPLOAD_LIMIT', 20),
        'upload_session_ttl_minutes' => 60,
    ],

    'moderation' => [
        // When true, every processed video waits for a human decision before it is distributed.
        'require_manual_review' => (bool) env('CAMPORA_REQUIRE_MANUAL_REVIEW', false),
        // Captions containing these terms are flagged for human review instead of auto-approved.
        'flag_terms' => array_filter(explode(',', (string) env('CAMPORA_FLAG_TERMS', ''))),
        // Reports on a single item that trigger high priority.
        'high_priority_report_threshold' => 3,
    ],

    'feed' => [
        'page_size' => 10,
        'candidate_pool' => 800,
        // Anonymous feed/discover/campus responses are identical for everyone; cache them briefly.
        'anonymous_cache_seconds' => (int) env('CAMPORA_ANON_CACHE_SECONDS', 60),
        'max_per_creator_per_page' => 2,
        'candidate_window_days' => 30,
        'university_boost' => 0.35,
        'interest_boost' => 0.25,
    ],
];
