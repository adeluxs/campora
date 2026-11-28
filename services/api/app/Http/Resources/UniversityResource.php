<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UniversityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'short_name' => $this->short_name,
            'slug' => $this->slug,
            'type' => $this->type,
            'country_code' => $this->country_code,
            'state' => $this->state,
            'city' => $this->city,
            'logo_url' => $this->logo_url,
            'cover_url' => $this->cover_url,
            'hashtag' => $this->hashtag,
            'supports_email_verification' => ! empty($this->email_domains),
            'stats' => $this->when(isset($this->students_count), fn () => [
                'verified_students' => $this->students_count,
                'videos' => $this->videos_count ?? null,
            ]),
        ];
    }
}
