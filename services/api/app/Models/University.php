<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class University extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'name', 'short_name', 'slug', 'type', 'country_code', 'state', 'city', 'email_domains', 'logo_url', 'cover_url',
        'hashtag', 'is_active',
    ];

    protected function casts(): array
    {
        return ['email_domains' => 'array', 'is_active' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function students(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    public function ownsEmail(string $email): bool
    {
        $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
        foreach ($this->email_domains ?? [] as $allowed) {
            $allowed = strtolower(ltrim($allowed, '@'));
            if ($domain === $allowed || str_ends_with($domain, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }
}
