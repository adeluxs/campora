<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserSetting extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'is_private', 'comment_permission', 'message_permission', 'show_in_campus_directory', 'low_data_mode', 'theme',
        'notification_preferences',
    ];

    protected $attributes = [
        'is_private' => false,
        'comment_permission' => 'everyone',
        'message_permission' => 'followers',
        'show_in_campus_directory' => false,
        'low_data_mode' => false,
        'theme' => 'system',
    ];

    protected function casts(): array
    {
        return [
            'is_private' => 'boolean',
            'show_in_campus_directory' => 'boolean',
            'low_data_mode' => 'boolean',
            'notification_preferences' => 'array',
        ];
    }
}
