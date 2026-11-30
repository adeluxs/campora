<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationDocument extends Model
{
    use HasUuids;

    protected $fillable = ['student_verification_id', 'kind', 'disk', 'path', 'mime_type', 'size_bytes', 'sha256', 'purge_after'];

    protected $hidden = ['disk', 'path', 'sha256'];

    protected function casts(): array
    {
        return ['purge_after' => 'datetime'];
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(StudentVerification::class, 'student_verification_id');
    }
}
