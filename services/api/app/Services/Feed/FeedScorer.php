<?php

namespace App\Services\Feed;

use Illuminate\Support\Facades\DB;

/**
 * Global quality × freshness score stored on videos.rank_score.
 *
 * Signals (PRD §Module 3): watch duration, completion rate, replays (via watch_ms), likes, shares, comments,
 * bookmarks, negative feedback and freshness. Engagement is smoothed by views so a handful of early likes does
 * not dominate, and raw view/like counts are never used on their own. Brand-new creators receive a small boost.
 */
class FeedScorer
{
    public const SQL = <<<'SQL'
        (
            (
                (videos.likes_count * 1.0 + videos.comments_count * 2.0 + videos.shares_count * 3.0
                 + videos.bookmarks_count * 2.0 + videos.completions_count * 1.5 - videos.negative_feedback_count * 4.0 + 2.0)
                / (videos.views_count + 10.0)
                + LEAST(1.0, CASE WHEN videos.views_count > 0 AND COALESCE(videos.duration_seconds, 0) > 0
                    THEN (videos.watch_ms_total / 1000.0) / (videos.views_count * videos.duration_seconds) ELSE 0.3 END) * 0.5
            )
            / POWER(1.0 + GREATEST(EXTRACT(EPOCH FROM (NOW() - COALESCE(videos.published_at, NOW()))) / 3600.0, 0) / 24.0, 1.2)
            + CASE WHEN (SELECT u.videos_count FROM users u WHERE u.id = videos.user_id) <= 3 THEN 0.05 ELSE 0 END
        )
        SQL;

    /** Recompute scores for videos published within the candidate window. Returns rows updated. */
    public function rescore(?string $videoId = null): int
    {
        $q = DB::table('videos')->where('status', 'published')->whereNull('deleted_at')
            ->where('published_at', '>=', now()->subDays(config('campora.feed.candidate_window_days') * 2));
        if ($videoId) {
            $q->where('id', $videoId);
        }

        return $q->update(['rank_score' => DB::raw(self::SQL)]);
    }
}
