<?php

namespace App\Models;

use App\Enums\ChallengeStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CampusChallenge extends Model
{
    use HasUuids;

    protected $fillable = [
        'slug', 'title', 'description', 'rules', 'type', 'hashtag', 'eligible_university_ids', 'students_only', 'sponsor_name',
        'prize_description', 'winner_selection', 'starts_at', 'ends_at', 'status', 'created_by',
    ];

    protected $attributes = ['status' => 'draft', 'students_only' => true, 'winner_selection' => 'jury'];

    protected function casts(): array
    {
        return [
            'eligible_university_ids' => 'array',
            'students_only' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => ChallengeStatus::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ChallengeEntry::class);
    }

    public function isOpenForEntries(): bool
    {
        return $this->status === ChallengeStatus::Active && now()->between($this->starts_at, $this->ends_at);
    }

    public function isEligibleUniversity(?string $universityId): bool
    {
        return empty($this->eligible_university_ids) || in_array($universityId, $this->eligible_university_ids, true);
    }
}
