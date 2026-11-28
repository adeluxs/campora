<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Public, minimal creator identity. Never includes email, phone, date of birth or verification evidence. */
class UserSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'name' => $this->name,
            'avatar_url' => $this->profile?->avatar_url,
            'is_verified_student' => $this->isVerifiedStudent(),
            'is_verified_creator' => (bool) $this->is_creator_verified,
            'account_type' => $this->account_type?->value,
            'university' => $this->when($this->isVerifiedStudent() && $this->relationLoaded('university') && $this->university,
                fn () => ['id' => $this->university->id, 'short_name' => $this->university->short_name, 'slug' => $this->university->slug]),
        ];
    }
}
