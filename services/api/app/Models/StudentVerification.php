<?php

namespace App\Models;

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentVerification extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id', 'university_id', 'method', 'status', 'student_status', 'institutional_email', 'matric_number_hash',
        'expected_graduation_year', 'submitted_at', 'decided_at', 'decided_by', 'decision_reason', 'verified_at', 'expires_at',
    ];

    protected $hidden = ['matric_number_hash'];

    protected function casts(): array
    {
        return [
            'method' => VerificationMethod::class,
            'status' => VerificationStatus::class,
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'verified_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VerificationDocument::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(VerificationHistory::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [VerificationStatus::AwaitingEmailCode, VerificationStatus::PendingReview], true);
    }
}
