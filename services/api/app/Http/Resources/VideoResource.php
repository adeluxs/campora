<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VideoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isOwner = $viewer && $viewer->id === $this->user_id;

        return [
            'id' => $this->id,
            'caption' => $this->caption,
            'creator' => new UserSummaryResource($this->whenLoaded('user')),
            'university' => $this->university ? [
                'id' => $this->university->id, 'name' => $this->university->name,
                'short_name' => $this->university->short_name, 'slug' => $this->university->slug,
            ] : null,
            'category' => $this->category ? ['slug' => $this->category->slug, 'name' => $this->category->name] : null,
            'hashtags' => $this->whenLoaded('hashtags', fn () => $this->hashtags->pluck('tag')),
            'sound' => $this->sound_title ? ['title' => $this->sound_title, 'attribution' => $this->sound_attribution] : null,
            'location' => $this->location_label,
            'playback' => [
                'hls_url' => $this->playback_url,
                'playback_id' => $this->playback_id,
                'provider' => $this->provider,
                'thumbnail_url' => $this->thumbnail_url,
                'duration_seconds' => $this->duration_seconds,
                'width' => $this->width,
                'height' => $this->height,
            ],
            'is_sponsored' => $this->is_sponsored,
            'visibility' => $this->visibility?->value,
            'comment_permission' => $this->comment_permission,
            'stats' => [
                'views' => $this->views_count,
                'likes' => $this->likes_count,
                'comments' => $this->comments_count,
                'shares' => $this->shares_count,
                'bookmarks' => $this->bookmarks_count,
            ],
            'viewer' => $this->getAttribute('viewer'),
            'share_url' => rtrim(config('app.frontend_url', config('app.url')), '/').'/v/'.$this->id,
            'published_at' => $this->published_at?->toIso8601String(),
            $this->mergeWhen($isOwner || ($viewer?->hasPermission('videos.moderate') ?? false), fn () => [
                'status' => $this->status?->value,
                'moderation_status' => $this->moderation_status?->value,
                'failure_reason' => $this->failure_reason,
                'scheduled_for' => $this->scheduled_for?->toIso8601String(),
                'publish_requested' => $this->publish_requested,
            ]),
        ];
    }
}
