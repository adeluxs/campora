<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\AccountType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUuids, Notifiable, SoftDeletes;

    protected $fillable = [
        'name', 'username', 'email', 'phone', 'password', 'date_of_birth', 'account_type', 'google_id',
    ];

    protected $hidden = ['password', 'remember_token', 'google_id'];

    /** @var array<string, bool> per-request permission cache */
    protected array $permissionCache = [];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'date_of_birth' => 'date',
            'restricted_until' => 'datetime',
            'student_verified_until' => 'datetime',
            'last_seen_at' => 'datetime',
            'is_creator_verified' => 'boolean',
            'password' => 'hashed',
            'account_type' => AccountType::class,
            'status' => AccountStatus::class,
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class);
    }

    public function university(): BelongsTo
    {
        return $this->belongsTo(University::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')->withPivot('university_id')->withTimestamps();
    }

    public function videos(): HasMany
    {
        return $this->hasMany(Video::class);
    }

    public function verifications(): HasMany
    {
        return $this->hasMany(StudentVerification::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'followee_id', 'follower_id');
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'followee_id');
    }

    public function isVerifiedStudent(): bool
    {
        return $this->university_id !== null
            && $this->student_verified_until !== null
            && $this->student_verified_until->isFuture();
    }

    public function isVerifiedStudentOf(?string $universityId): bool
    {
        return $universityId !== null && $this->isVerifiedStudent() && $this->university_id === $universityId;
    }

    public function isActive(): bool
    {
        return $this->status === AccountStatus::Active
            || ($this->status === AccountStatus::Restricted && $this->restricted_until?->isPast());
    }

    /** Viewers can watch and interact; publishing requires a creator account, business account or student verification. */
    public function canPublishVideos(): bool
    {
        return $this->isActive() && $this->email_verified_at !== null && (
            $this->isVerifiedStudent()
            || in_array($this->account_type, [AccountType::Creator, AccountType::Business], true)
        );
    }

    public function hasRole(string $role): bool
    {
        return $this->roles->contains('name', $role);
    }

    public function hasPermission(string $permission): bool
    {
        if (array_key_exists($permission, $this->permissionCache)) {
            return $this->permissionCache[$permission];
        }

        $this->loadMissing('roles.permissions');
        $allowed = $this->roles->contains(fn (Role $role) => $role->name === 'super_admin'
            || $role->permissions->contains('name', $permission));

        return $this->permissionCache[$permission] = $allowed;
    }

    public function isStaff(): bool
    {
        $this->loadMissing('roles');

        return $this->roles->isNotEmpty();
    }

    public function hasBlocked(string $userId): bool
    {
        return \DB::table('blocks')->where('blocker_id', $this->id)->where('blocked_id', $userId)->exists();
    }

    public function isBlockedEitherWay(string $userId): bool
    {
        return \DB::table('blocks')
            ->where(fn ($q) => $q->where('blocker_id', $this->id)->where('blocked_id', $userId))
            ->orWhere(fn ($q) => $q->where('blocker_id', $userId)->where('blocked_id', $this->id))
            ->exists();
    }

    /** IDs of users this user has blocked or been blocked by. */
    public function blockedUserIds(): array
    {
        return \DB::table('blocks')->where('blocker_id', $this->id)->pluck('blocked_id')
            ->merge(\DB::table('blocks')->where('blocked_id', $this->id)->pluck('blocker_id'))
            ->unique()->values()->all();
    }

    public function isFollowing(string $userId): bool
    {
        return \DB::table('follows')->where('follower_id', $this->id)->where('followee_id', $userId)->exists();
    }

    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }
}
