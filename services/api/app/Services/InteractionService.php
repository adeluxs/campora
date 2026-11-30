<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use App\Notifications\ActivityNotification;
use App\Support\DomainError;
use Illuminate\Support\Facades\DB;

/**
 * Social actions. Each write and its denormalised counter update happen in one transaction, and duplicate
 * actions (double-tap like, repeated follow) are idempotent via primary keys.
 */
class InteractionService
{
    public function like(User $user, Video $video): bool
    {
        $this->assertCanInteract($user, $video);

        return DB::transaction(function () use ($user, $video) {
            $inserted = DB::table('likes')->insertOrIgnore(['user_id' => $user->id, 'video_id' => $video->id, 'created_at' => now()]);
            if ($inserted) {
                Video::whereKey($video->id)->increment('likes_count');
                User::whereKey($video->user_id)->increment('likes_received_count');
                if ($video->user_id !== $user->id) {
                    $this->notifyOnce($video->user, 'video_liked', $user, ['video_id' => $video->id]);
                }
            }

            return (bool) $inserted;
        });
    }

    public function unlike(User $user, Video $video): bool
    {
        return DB::transaction(function () use ($user, $video) {
            $deleted = DB::table('likes')->where('user_id', $user->id)->where('video_id', $video->id)->delete();
            if ($deleted) {
                Video::whereKey($video->id)->where('likes_count', '>', 0)->decrement('likes_count');
                User::whereKey($video->user_id)->where('likes_received_count', '>', 0)->decrement('likes_received_count');
            }

            return (bool) $deleted;
        });
    }

    public function bookmark(User $user, Video $video): bool
    {
        $this->assertCanInteract($user, $video);

        return DB::transaction(function () use ($user, $video) {
            $inserted = DB::table('bookmarks')->insertOrIgnore(['user_id' => $user->id, 'video_id' => $video->id, 'created_at' => now()]);
            if ($inserted) {
                Video::whereKey($video->id)->increment('bookmarks_count');
            }

            return (bool) $inserted;
        });
    }

    public function unbookmark(User $user, Video $video): bool
    {
        return DB::transaction(function () use ($user, $video) {
            $deleted = DB::table('bookmarks')->where('user_id', $user->id)->where('video_id', $video->id)->delete();
            if ($deleted) {
                Video::whereKey($video->id)->where('bookmarks_count', '>', 0)->decrement('bookmarks_count');
            }

            return (bool) $deleted;
        });
    }

    public function share(?User $user, Video $video, string $channel): void
    {
        DB::transaction(function () use ($user, $video, $channel) {
            DB::table('shares')->insert(['user_id' => $user?->id, 'video_id' => $video->id, 'channel' => $channel, 'created_at' => now()]);
            Video::whereKey($video->id)->increment('shares_count');
        });
    }

    /** Watch signal from the player. One counted view per viewer per video per hour. */
    public function recordView(?User $user, ?string $viewerKey, Video $video, int $watchMs, int $replays = 0): void
    {
        $durationMs = (int) (($video->duration_seconds ?? 0) * 1000);
        $watchMs = max(0, min($watchMs, $durationMs > 0 ? $durationMs * 5 : 600000));
        $completed = $durationMs > 0 && $watchMs >= $durationMs * 0.9;

        $recent = DB::table('video_views')->where('video_id', $video->id)
            ->when($user, fn ($q) => $q->where('user_id', $user->id), fn ($q) => $q->where('viewer_key', $viewerKey))
            ->where('created_at', '>=', now()->subHour())->exists();

        DB::transaction(function () use ($user, $viewerKey, $video, $watchMs, $completed, $replays, $recent) {
            DB::table('video_views')->insert([
                'video_id' => $video->id,
                'user_id' => $user?->id,
                'viewer_key' => $user ? null : $viewerKey,
                'watch_ms' => $watchMs,
                'completed' => $completed,
                'replays' => min($replays, 255),
                'created_at' => now(),
            ]);
            if (! $recent && ($user?->id !== $video->user_id)) {
                Video::whereKey($video->id)->update([
                    'views_count' => DB::raw('views_count + 1'),
                    'watch_ms_total' => DB::raw('watch_ms_total + '.(int) $watchMs),
                    'completions_count' => DB::raw('completions_count + '.($completed ? 1 : 0)),
                ]);
            }
        });
    }

    public function notInterested(User $user, Video $video): void
    {
        DB::transaction(function () use ($user, $video) {
            $inserted = DB::table('video_feedback')->insertOrIgnore([
                'user_id' => $user->id, 'video_id' => $video->id, 'type' => 'not_interested', 'created_at' => now(),
            ]);
            if ($inserted) {
                Video::whereKey($video->id)->increment('negative_feedback_count');
            }
        });
    }

    public function comment(User $user, Video $video, string $body, ?string $parentId): Comment
    {
        $this->assertCanInteract($user, $video);
        $this->assertCanComment($user, $video);

        $parent = null;
        if ($parentId) {
            $parent = Comment::where('video_id', $video->id)->whereKey($parentId)->firstOrFail();
            if ($parent->parent_id) {
                $parent = $parent->parent; // flatten to a single level of replies
            }
        }

        return DB::transaction(function () use ($user, $video, $body, $parent) {
            $comment = Comment::create([
                'video_id' => $video->id,
                'user_id' => $user->id,
                'parent_id' => $parent?->id,
                'body' => trim($body),
            ]);
            Video::whereKey($video->id)->increment('comments_count');
            if ($parent) {
                $parent->increment('replies_count');
                if ($parent->user_id !== $user->id) {
                    $parent->user->notify(new ActivityNotification('comment_replied', $this->actor($user) + [
                        'video_id' => $video->id, 'comment_id' => $comment->id,
                    ]));
                }
            }
            if ($video->user_id !== $user->id) {
                $video->user->notify(new ActivityNotification('video_commented', $this->actor($user) + [
                    'video_id' => $video->id, 'comment_id' => $comment->id, 'excerpt' => mb_substr($comment->body, 0, 80),
                ]));
            }

            return $comment;
        });
    }

    public function deleteComment(Comment $comment): void
    {
        DB::transaction(function () use ($comment) {
            $comment->delete();
            Video::whereKey($comment->video_id)->where('comments_count', '>', 0)->decrement('comments_count');
            if ($comment->parent_id) {
                Comment::whereKey($comment->parent_id)->where('replies_count', '>', 0)->decrement('replies_count');
            }
        });
    }

    public function follow(User $follower, User $followee): bool
    {
        if ($follower->id === $followee->id) {
            throw new DomainError('cannot_follow_self', 'You cannot follow yourself.');
        }
        if ($follower->isBlockedEitherWay($followee->id)) {
            throw new DomainError('blocked', 'You cannot follow this account.', 403);
        }

        return DB::transaction(function () use ($follower, $followee) {
            $inserted = DB::table('follows')->insertOrIgnore([
                'follower_id' => $follower->id, 'followee_id' => $followee->id, 'created_at' => now(),
            ]);
            if ($inserted) {
                User::whereKey($follower->id)->increment('following_count');
                User::whereKey($followee->id)->increment('followers_count');
                $this->notifyOnce($followee, 'new_follower', $follower, []);
            }

            return (bool) $inserted;
        });
    }

    public function unfollow(User $follower, User $followee): bool
    {
        return DB::transaction(function () use ($follower, $followee) {
            $deleted = DB::table('follows')->where('follower_id', $follower->id)->where('followee_id', $followee->id)->delete();
            if ($deleted) {
                User::whereKey($follower->id)->where('following_count', '>', 0)->decrement('following_count');
                User::whereKey($followee->id)->where('followers_count', '>', 0)->decrement('followers_count');
            }

            return (bool) $deleted;
        });
    }

    public function block(User $blocker, User $blocked): void
    {
        if ($blocker->id === $blocked->id) {
            throw new DomainError('cannot_block_self', 'You cannot block yourself.');
        }
        DB::transaction(function () use ($blocker, $blocked) {
            DB::table('blocks')->insertOrIgnore(['blocker_id' => $blocker->id, 'blocked_id' => $blocked->id, 'created_at' => now()]);
            $this->unfollow($blocker, $blocked);
            $this->unfollow($blocked, $blocker);
        });
    }

    public function unblock(User $blocker, User $blocked): void
    {
        DB::table('blocks')->where('blocker_id', $blocker->id)->where('blocked_id', $blocked->id)->delete();
    }

    public function assertCanInteract(User $user, Video $video): void
    {
        if (! $video->isVisibleTo($user) || ! $video->isDistributable()) {
            throw new DomainError('not_found', 'The requested resource was not found.', 404);
        }
    }

    private function assertCanComment(User $user, Video $video): void
    {
        $allowed = match ($video->comment_permission) {
            'nobody' => false,
            'followers' => $user->id === $video->user_id || $user->isFollowing($video->user_id),
            default => true,
        };
        if (! $allowed) {
            throw new DomainError('comments_restricted', 'The creator has limited who can comment on this video.', 403);
        }
    }

    private function actor(User $user): array
    {
        return ['actor' => ['id' => $user->id, 'username' => $user->username, 'name' => $user->name]];
    }

    /** Avoid notification spam from like/unlike or follow/unfollow toggling. */
    private function notifyOnce(User $recipient, string $kind, User $actor, array $data): void
    {
        $key = "notified:{$kind}:{$recipient->id}:{$actor->id}:".($data['video_id'] ?? '');
        if (cache()->add($key, 1, now()->addDay())) {
            $recipient->notify(new ActivityNotification($kind, $this->actor($actor) + $data));
        }
    }
}
