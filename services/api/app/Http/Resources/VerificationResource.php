<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Student-facing view of their own verification. Evidence files are never linked here. */
class VerificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'university' => new UniversityResource($this->whenLoaded('university')),
            'method' => $this->method?->value,
            'status' => $this->status?->value,
            'student_status' => $this->student_status,
            'institutional_email' => $this->institutional_email,
            'expected_graduation_year' => $this->expected_graduation_year,
            'decision_reason' => $this->decision_reason,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'documents_count' => $this->whenCounted('documents'),
        ];
    }
}
