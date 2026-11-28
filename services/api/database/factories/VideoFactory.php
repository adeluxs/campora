<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Video;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Video> */
class VideoFactory extends Factory
{
    protected $model = Video::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->creator(),
            'caption' => fake()->sentence(),
            'provider' => 'fake',
            'provider_asset_id' => 'fake_asset_'.Str::random(12),
            'status' => 'awaiting_upload',
            'moderation_status' => 'pending',
            'visibility' => 'public',
            'duration_seconds' => 30,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'moderation_status' => 'approved',
            'publish_requested' => true,
            'published_at' => now()->subMinutes(random_int(1, 600)),
            'playback_url' => 'https://example.invalid/v.m3u8',
        ]);
    }
}
