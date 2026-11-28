<?php

namespace Database\Factories;

use App\Models\University;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<University> */
class UniversityFactory extends Factory
{
    protected $model = University::class;

    public function definition(): array
    {
        $short = strtoupper(Str::random(4));

        return [
            'name' => 'University of '.fake()->city(),
            'short_name' => $short,
            'slug' => strtolower($short).'-'.Str::lower(Str::random(4)),
            'type' => 'university',
            'country_code' => 'NG',
            'state' => 'Lagos',
            'email_domains' => [strtolower($short).'.edu.ng'],
            'is_active' => true,
        ];
    }
}
