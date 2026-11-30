<?php

namespace App\Services\Feed;

use App\Models\User;
use App\Models\Video;
use App\Models\VideoCategory;
use App\Support\Cursor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FeedService
{
    private const WITH = ['user.profile', 'user.university', 'university', 'category', 'hashtags'];

    /**
     * For You: global rank score plus per-viewer boosts (own university, chosen interests), with creator diversity.
     * Keyset-paginated on (score, id) so pages stay stable between scoring runs.
     *
     * @return array{items: Collection, next_cursor: ?string}
     */
    public function forYou(?User $viewer, ?string $cursor, ?int $limit = null): array
    {
        $limit ??= config('campora.feed.page_size');
        [$expr, $bindings] = $this->personalScore($viewer);

        $q = $this->base($viewer)
            ->select('videos.*')
            ->selectRaw("$expr AS feed_score", $bindings)
            ->where('videos.published_at', '>=', now()->subDays(config('campora.feed.candidate_window_days')));

        if ($viewer) {
            // Personal scoring only over a bounded candidate set (index-backed), not the whole window:
            // the best videos overall plus the best from the viewer's own campus.
            $window = now()->subDays(config('campora.feed.candidate_window_days'));
            $top = Video::query()->distributable()->select('videos.id')->where('videos.published_at', '>=', $window)
                ->orderByDesc('videos.rank_score')->limit(config('campora.feed.candidate_pool', 800));
            if ($viewer->university_id) {
                $top->union(Video::query()->distributable()->select('videos.id')->where('videos.published_at', '>=', $window)
                    ->where('videos.university_id', $viewer->university_id)->orderByDesc('videos.rank_score')->limit(300));
            }
            $q->whereIn('videos.id', $top);
            $q->where('videos.user_id', '!=', $viewer->id)
                ->whereNotIn('videos.id', DB::table('video_views')->select('video_id')
                    ->where('user_id', $viewer->id)->where('completed', true)->where('created_at', '>=', now()->subDays(3)));
        }

        if ($c = Cursor::decode($cursor)) {
            $q->whereRaw("($expr, videos.id) < (CAST(? AS double precision), CAST(? AS uuid))", [...$bindings, $c['s'], $c['id']]);
        }

        $rows = $q->orderByRaw("$expr DESC", $bindings)->orderByDesc('videos.id')->limit($limit * 3)->get();

        // Creator diversity: at most N videos per creator per page.
        $max = config('campora.feed.max_per_creator_per_page');
        $perCreator = [];
        $items = collect();
        foreach ($rows as $row) {
            if (($perCreator[$row->user_id] ?? 0) >= $max) {
                continue;
            }
            $perCreator[$row->user_id] = ($perCreator[$row->user_id] ?? 0) + 1;
            $items->push($row);
            if ($items->count() === $limit) {
                break;
            }
        }

        $last = $items->last();
        $next = ($last && $rows->count() >= $limit) ? Cursor::encode(['s' => (string) $last->feed_score, 'id' => $last->id]) : null;

        return ['items' => ViewerState::attach($items, $viewer), 'next_cursor' => $next];
    }

    public function following(User $viewer, ?string $cursor, ?int $limit = null): array
    {
        $q = $this->base($viewer)->whereIn('videos.user_id',
            DB::table('follows')->select('followee_id')->where('follower_id', $viewer->id));

        return $this->chronological($q, $viewer, $cursor, $limit);
    }

    public function university(string $universityId, ?User $viewer, ?string $cursor, ?int $limit = null): array
    {
        return $this->chronological($this->base($viewer)->where('videos.university_id', $universityId), $viewer, $cursor, $limit);
    }

    public function creator(User $creator, ?User $viewer, ?string $cursor, ?int $limit = null): array
    {
        $visibility = ['public'];
        if ($viewer && $viewer->id === $creator->id) {
            $visibility = ['public', 'followers', 'private'];
        } elseif ($viewer && $viewer->isFollowing($creator->id)) {
            $visibility = ['public', 'followers'];
        }
        $q = Video::query()->with(self::WITH)->where('videos.user_id', $creator->id)
            ->where('status', 'published')->where('moderation_status', 'approved')->whereIn('visibility', $visibility);

        return $this->chronological($q, $viewer, $cursor, $limit);
    }

    public function hashtag(int $hashtagId, ?User $viewer, ?string $cursor, ?int $limit = null): array
    {
        $q = $this->base($viewer)->whereIn('videos.id', DB::table('video_hashtags')->select('video_id')->where('hashtag_id', $hashtagId));

        return $this->chronological($q, $viewer, $cursor, $limit);
    }

    public function trending(?User $viewer, int $limit = 12, ?string $universityId = null): Collection
    {
        $q = $this->base($viewer)->where('videos.published_at', '>=', now()->subDays(7));
        if ($universityId) {
            $q->where('videos.university_id', $universityId);
        }

        return ViewerState::attach($q->orderByDesc('rank_score')->orderByDesc('videos.id')->limit($limit)->get(), $viewer);
    }

    /** Distributable videos minus anything from blocked or muted accounts. */
    public function base(?User $viewer): Builder
    {
        $q = Video::query()->with(self::WITH)->distributable();
        // Private accounts only reach their followers.
        $private = DB::table('user_settings')->select('user_id')->where('is_private', true);
        if ($viewer) {
            $private->whereNotIn('user_id', DB::table('follows')->select('followee_id')->where('follower_id', $viewer->id))
                ->where('user_id', '!=', $viewer->id);
        }
        $q->whereNotIn('videos.user_id', $private);
        if ($viewer) {
            $hidden = $viewer->blockedUserIds();
            $muted = DB::table('mutes')->where('muter_id', $viewer->id)->pluck('muted_id')->all();
            $exclude = array_values(array_unique([...$hidden, ...$muted]));
            if ($exclude) {
                $q->whereNotIn('videos.user_id', $exclude);
            }
            $q->whereNotIn('videos.id', DB::table('video_feedback')->select('video_id')->where('user_id', $viewer->id));
        }

        return $q;
    }

    private function chronological(Builder $q, ?User $viewer, ?string $cursor, ?int $limit): array
    {
        $limit ??= config('campora.feed.page_size');
        if ($c = Cursor::decode($cursor)) {
            $q->whereRaw('(videos.published_at, videos.id) < (CAST(? AS timestamp), CAST(? AS uuid))', [$c['t'], $c['id']]);
        }
        $items = $q->orderByDesc('videos.published_at')->orderByDesc('videos.id')->limit($limit + 1)->get();
        $hasMore = $items->count() > $limit;
        $items = $items->take($limit)->values();
        $last = $items->last();
        $next = $hasMore && $last ? Cursor::encode(['t' => $last->published_at->format('Y-m-d H:i:s.u'), 'id' => $last->id]) : null;

        return ['items' => ViewerState::attach($items, $viewer), 'next_cursor' => $next];
    }

    /** @return array{0: string, 1: array} */
    private function personalScore(?User $viewer): array
    {
        if (! $viewer) {
            return ['videos.rank_score', []];
        }
        $cfg = config('campora.feed');
        $parts = ['videos.rank_score'];
        $bindings = [];
        if ($viewer->university_id) {
            $parts[] = 'CASE WHEN videos.university_id = CAST(? AS uuid) THEN CAST(? AS double precision) ELSE 0 END';
            array_push($bindings, $viewer->university_id, $cfg['university_boost']);
        }
        $interests = $viewer->profile?->interests ?? [];
        $categoryIds = $interests ? VideoCategory::whereIn('slug', $interests)->pluck('id')->all() : [];
        if ($categoryIds) {
            $parts[] = 'CASE WHEN videos.category_id IN ('.implode(',', array_map('intval', $categoryIds)).') THEN CAST(? AS double precision) ELSE 0 END';
            $bindings[] = $cfg['interest_boost'];
        }

        return ['('.implode(' + ', $parts).')', $bindings];
    }
}
