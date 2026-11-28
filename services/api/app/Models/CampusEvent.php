<?php

namespace App\Models;

use App\Enums\EventStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CampusEvent extends Model
{
    use HasUuids;

    protected $fillable = [
        'university_id', 'organizer_id', 'title', 'description', 'category', 'venue', 'starts_at', 'ends_at', 'cover_url',
        'ticket_url', 'status', 'reviewed_by', 'review_note',
    ];

    protected $attributes = ['status' => 'pending', 'category' => 'other'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'status' => EventStatus::class];
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }
}
