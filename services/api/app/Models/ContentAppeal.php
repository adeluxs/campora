<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentAppeal extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'moderation_action_id', 'message', 'status', 'reviewed_by', 'review_note'];

    protected $attributes = ['status' => 'open'];

    public function action(): BelongsTo
    {
        return $this->belongsTo(ModerationAction::class, 'moderation_action_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
