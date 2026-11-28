<?php

namespace App\Models;

use App\Enums\ModerationStatus;
use App\Enums\VideoStatus;
use App\Enums\Visibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Video extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'user_id', 'university_id', 'category_id', 'caption', 'sound_title', 'sound_attribution', 'location_label',
        'status', 'visibility', 'moderation_status', 'comment_permission', 'is_sponsored', 'publish_requested', 'provider',
        'provider_asset_id', 'provider_upload_id', 'playback_id', 'playback_url', 'thumbnail_url', 'duration_seconds',
        'width', 'height', 'failure_reason', 'scheduled_for', 'published_at',
    ];

    protected $attributes = [
        'status' => 'awaiting_upload',
        'visibility' => 'public',
        'moderation_status' => 'pending',
        'comment_permission' => 'everyone',
    ];

    protected function casts(): array
    {
        return [
            'status' => VideoStatus::class,
            'moderation_status' => ModerationStatus::class,
            'visibility' => Visibility::class,
            'is_sponsored' => 'boolean',
            'publish_requested' => 'boolean',
            'duration_seconds' => 'float',
            'scheduled_for' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VideoCategory::class, 'category_id');
    }

    public function hashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class, 'video_hashtags');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /** Published, approved, publicly visible videos from active, non-deleted creators. */
    public function scopeDistributable(Builder $query): Builder
    {
        return $query->where('videos.status', VideoStatus::Published)
            ->where('videos.moderation_status', ModerationStatus::Approved)
            ->where('videos.visibility', Visibility::Public)
            ->whereHas('user', fn (Builder $q) => $q->where('status', '!=', 'suspended'));
    }

    public function isDistributable(): bool
    {
        return $this->status === VideoStatus::Published
            && $this->moderation_status === ModerationStatus::Approved;
    }

    /** Whether the given viewer (null = anonymous) may see this video. */
    public function isVisibleTo(?User $viewer): bool
    {
        if ($viewer && $viewer->id === $this->user_id) {
            return $this->status !== VideoStatus::Removed;
        }
        if ($viewer && ($viewer->hasPermission('videos.moderate'))) {
            return true;
        }
        if (! $this->isDistributable() || $this->user?->status?->value === 'suspended') {
            return false;
        }
        if ($viewer && $viewer->isBlockedEitherWay($this->user_id)) {
            return false;
        }
        // A private account's videos are only visible to its followers.
        if ($this->user?->settings?->is_private && ! ($viewer && $viewer->isFollowing($this->user_id))) {
            return false;
        }

        return match ($this->visibility) {
            Visibility::Public => true,
            Visibility::Followers => $viewer !== null && $viewer->isFollowing($this->user_id),
            Visibility::Private => false,
        };
    }
}
