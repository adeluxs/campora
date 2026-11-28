<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'video_id' => $this->video_id,
            'parent_id' => $this->parent_id,
            'body' => $this->status === 'visible' ? $this->body : null,
            'status' => $this->status,
            'author' => new UserSummaryResource($this->whenLoaded('user')),
            'replies_count' => $this->replies_count,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
