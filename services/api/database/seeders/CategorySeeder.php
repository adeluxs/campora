<?php

namespace Database\Seeders;

use App\Models\VideoCategory;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /** The ten content pillars from the product blueprint. */
    public const CATEGORIES = [
        'comedy' => 'Entertainment & Comedy',
        'education' => 'Education & Knowledge',
        'fashion' => 'Fashion & Lifestyle',
        'music-dance' => 'Music & Dance',
        'sports' => 'Sports & Competitions',
        'campus-news' => 'Campus News & Events',
        'student-business' => 'Student Businesses',
        'relationships' => 'Relationships & Conversations',
        'tech' => 'Technology & Innovation',
        'talent' => 'Talent Discovery',
    ];

    public function run(): void
    {
        $i = 0;
        foreach (self::CATEGORIES as $slug => $name) {
            VideoCategory::updateOrCreate(['slug' => $slug], ['name' => $name, 'sort_order' => $i++, 'is_active' => true]);
        }
    }
}
