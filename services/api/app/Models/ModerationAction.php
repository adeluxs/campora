<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ModerationAction extends Model
{
    use HasUuids;

    protected $fillable = ['moderator_id', 'target_type', 'target_id', 'content_report_id', 'action', 'reason', 'policy'];

    public function target(): MorphTo
    {
        return $this->morphTo();
    }
}
