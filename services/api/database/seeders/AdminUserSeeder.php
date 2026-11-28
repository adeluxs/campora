<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Creates the first super admin from CAMPORA_ADMIN_EMAIL / CAMPORA_ADMIN_PASSWORD when both are set. */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('CAMPORA_ADMIN_EMAIL');
        $password = env('CAMPORA_ADMIN_PASSWORD');
        if (! $email || ! $password) {
            $this->command?->warn('CAMPORA_ADMIN_EMAIL / CAMPORA_ADMIN_PASSWORD not set; skipping admin creation.');

            return;
        }
        $user = User::firstOrCreate(['email' => strtolower($email)], [
            'name' => 'Campora Admin', 'username' => 'campora_admin', 'password' => $password, 'date_of_birth' => '1990-01-01',
        ]);
        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
        $user->profile()->firstOrCreate([]);
        $user->settings()->firstOrCreate([]);
        $user->roles()->syncWithoutDetaching([Role::where('name', 'super_admin')->value('id') => ['university_id' => null]]);
    }
}
