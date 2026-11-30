<?php

namespace App\Models;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ContentReport extends Model
{
    use HasUuids;

    protected $fillable = [
        'reporter_id', 'reportable_type', 'reportable_id', 'reason', 'details', 'status', 'priority', 'resolved_by',
        'resolved_at', 'resolution_note',
    ];

    protected $attributes = ['status' => 'open', 'priority' => 'normal'];

    protected function casts(): array
    {
        return ['reason' => ReportReason::class, 'status' => ReportStatus::class, 'resolved_at' => 'datetime'];
    }

    public function reportable(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }
}
