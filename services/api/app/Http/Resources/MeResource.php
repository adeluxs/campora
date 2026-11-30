<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/** The authenticated user's own account. Private fields appear only here. */
class MeResource extends ProfileResource
{
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('roles.permissions');

        return parent::toArray($request) + [
            'email' => $this->email,
            'phone' => $this->phone,
            'email_verified' => $this->email_verified_at !== null,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'status' => $this->status?->value,
            'restricted_until' => $this->restricted_until?->toIso8601String(),
            'student_verified_until' => $this->student_verified_until?->toIso8601String(),
            'can_publish' => $this->canPublishVideos(),
            'interests' => $this->profile?->interests ?? [],
            'department' => $this->profile?->department,
            'graduation_year' => $this->profile?->graduation_year,
            'settings' => $this->settings ? $this->settings->only([
                'is_private', 'comment_permission', 'message_permission', 'show_in_campus_directory', 'low_data_mode', 'theme',
            ]) : null,
            'roles' => $this->roles->pluck('name'),
            'permissions' => $this->roles->flatMap->permissions->pluck('name')->unique()->values(),
        ];
    }
}
