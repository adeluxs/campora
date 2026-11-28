<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['bio', 'avatar_url', 'website', 'interests', 'department', 'graduation_year'];

    protected function casts(): array
    {
        return ['interests' => 'array'];
    }
}
