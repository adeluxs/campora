<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChallengeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'description' => $this->description,
            'rules' => $this->rules,
            'type' => $this->type,
            'hashtag' => $this->hashtag,
            'students_only' => $this->students_only,
            'eligible_university_ids' => $this->eligible_university_ids,
            'sponsor_name' => $this->sponsor_name,
            'prize_description' => $this->prize_description,
            'winner_selection' => $this->winner_selection,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'status' => $this->status?->value,
            'is_open' => $this->isOpenForEntries(),
            'entries_count' => $this->entries_count ?? null,
        ];
    }
}
