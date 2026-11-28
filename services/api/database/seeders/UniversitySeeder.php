<?php

namespace Database\Seeders;

use App\Models\University;
use Illuminate\Database\Seeder;

class UniversitySeeder extends Seeder
{
    /**
     * Launch candidates named in the blueprint. Student email domains are intentionally left empty:
     * an institution's general domain also covers staff, so only confirmed student-only domains should be
     * added (via the admin API) before institutional-email verification is enabled for a campus.
     */
    public const UNIVERSITIES = [
        ['University of Lagos', 'UNILAG', 'unilag', 'university', 'Lagos', 'Akoka'],
        ['Yaba College of Technology', 'YABATECH', 'yabatech', 'polytechnic', 'Lagos', 'Yaba'],
        ['Obafemi Awolowo University', 'OAU', 'oau', 'university', 'Osun', 'Ile-Ife'],
        ['University of Ibadan', 'UI', 'ui', 'university', 'Oyo', 'Ibadan'],
        ['Federal University of Technology, Akure', 'FUTA', 'futa', 'university', 'Ondo', 'Akure'],
        ['University of Nigeria, Nsukka', 'UNN', 'unn', 'university', 'Enugu', 'Nsukka'],
    ];

    public function run(): void
    {
        foreach (self::UNIVERSITIES as [$name, $short, $slug, $type, $state, $city]) {
            University::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'short_name' => $short, 'type' => $type, 'country_code' => 'NG',
                'state' => $state, 'city' => $city, 'hashtag' => strtolower($short), 'is_active' => true,
            ]);
        }
    }
}
