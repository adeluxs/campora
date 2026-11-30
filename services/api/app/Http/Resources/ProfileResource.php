<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProfileResource extends UserSummaryResource
{
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return parent::toArray($request) + [
            'bio' => $this->profile?->bio,
            'website' => $this->profile?->website,
            'is_private' => (bool) $this->settings?->is_private,
            'stats' => [
                'followers' => $this->followers_count,
                'following' => $this->following_count,
                'likes' => $this->likes_received_count,
                'videos' => $this->videos_count,
            ],
            'viewer' => $viewer ? [
                'is_self' => $viewer->id === $this->id,
                'following' => $viewer->id !== $this->id && $viewer->isFollowing($this->id),
                'blocked' => $viewer->id !== $this->id && $viewer->hasBlocked($this->id),
            ] : null,
            'joined_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
