<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Hashtag extends Model
{
    protected $fillable = ['tag', 'videos_count'];

    public function videos(): BelongsToMany
    {
        return $this->belongsToMany(Video::class, 'video_hashtags');
    }
}
