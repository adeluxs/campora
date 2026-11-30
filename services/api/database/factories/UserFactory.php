<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\University;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => strtolower(Str::random(3).fake()->unique()->numerify('user####')),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => 'password123',
            'date_of_birth' => now()->subYears(20)->toDateString(),
            'account_type' => 'viewer',
            'status' => 'active',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            $user->profile()->firstOrCreate([]);
            $user->settings()->firstOrCreate([]);
        });
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function creator(): static
    {
        return $this->state(fn () => ['account_type' => 'creator']);
    }

    public function student(?University $university = null): static
    {
        return $this->state(fn () => [
            'university_id' => $university?->id ?? University::factory(),
            'student_verified_until' => now()->addYear(),
        ]);
    }

    public function withRole(string $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->roles()->attach(Role::where('name', $role)->value('id')));
    }
}
