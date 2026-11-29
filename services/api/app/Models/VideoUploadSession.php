<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class VideoUploadSession extends Model
{
    use HasUuids;

    protected $fillable = ['video_id', 'user_id', 'provider', 'provider_upload_id', 'upload_length', 'expires_at', 'completed_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'completed_at' => 'datetime'];
    }
}
