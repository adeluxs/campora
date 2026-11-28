<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public const PERMISSIONS = [
        'admin.access' => 'Open the admin dashboard',
        'users.manage' => 'View, restrict, suspend and restore users',
        'roles.manage' => 'Assign staff roles',
        'verifications.review' => 'Review student verification evidence and decide',
        'videos.moderate' => 'Approve or remove videos',
        'reports.manage' => 'Resolve content reports',
        'appeals.review' => 'Decide moderation appeals',
        'universities.manage' => 'Create and edit universities',
        'events.manage' => 'Approve Campus Radar events',
        'challenges.manage' => 'Create and finalise challenges',
        'audit.view' => 'View the audit log',
    ];

    public const ROLES = [
        'super_admin' => ['Super administrator', ['*']],
        'admin' => ['Administrator', ['admin.access', 'users.manage', 'verifications.review', 'videos.moderate', 'reports.manage',
            'appeals.review', 'universities.manage', 'events.manage', 'challenges.manage', 'audit.view']],
        'moderator' => ['Content moderator', ['admin.access', 'videos.moderate', 'reports.manage', 'appeals.review']],
        'verification_reviewer' => ['Verification reviewer', ['admin.access', 'verifications.review']],
        'campus_ambassador' => ['Campus ambassador', ['admin.access', 'events.manage']],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => $label) {
            Permission::updateOrCreate(['name' => $name], ['label' => $label]);
        }
        foreach (self::ROLES as $name => [$label, $perms]) {
            $role = Role::updateOrCreate(['name' => $name], ['label' => $label]);
            $ids = $perms === ['*'] ? Permission::pluck('id') : Permission::whereIn('name', $perms)->pluck('id');
            $role->permissions()->sync($ids);
        }
    }
}
