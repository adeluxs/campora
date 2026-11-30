<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CampusEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'category' => $this->category,
            'venue' => $this->venue,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'cover_url' => $this->cover_url,
            'ticket_url' => $this->ticket_url,
            'status' => $this->status?->value,
            'university' => $this->university ? ['slug' => $this->university->slug, 'short_name' => $this->university->short_name] : null,
            'organizer' => new UserSummaryResource($this->whenLoaded('organizer')),
        ];
    }
}
