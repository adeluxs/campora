<?php

namespace Database\Seeders;

use App\Models\CampusChallenge;
use App\Models\CampusEvent;
use App\Models\University;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoCategory;
use App\Services\Feed\FeedScorer;
use App\Services\Video\VideoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Local-only sample content so the web and mobile clients have something to render. Never run in production. */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder refuses to run in production.');

            return;
        }
        $this->call(DatabaseSeeder::class);
        $videos = app(VideoService::class);
        $categories = VideoCategory::pluck('id', 'slug');
        $captions = [
            ['comedy', 'When the lecturer says "this won\'t be in the exam" 😭 #campuslife #exams'],
            ['music-dance', 'Faculty week dance-off, who won? #facultyweek #dance'],
            ['education', 'Integration by parts in 60 seconds #studyhack #maths'],
            ['fashion', 'Outfit check before convocation #convocation #ootd'],
            ['student-business', 'My small chops business pays my rent now #studentbusiness'],
            ['sports', 'Inter-faculty football final highlights #sports'],
            ['tech', 'Built a hostel-booking app this semester #tech #buildinpublic'],
            ['campus-news', 'Library now open 24/7 during exams #campusnews'],
        ];

        foreach (University::all() as $u) {
            for ($i = 1; $i <= 3; $i++) {
                $user = User::firstOrCreate(['username' => strtolower($u->short_name).'_creator'.$i], [
                    'name' => $u->short_name.' Creator '.$i, 'email' => strtolower($u->short_name)."creator{$i}@example.test",
                    'password' => 'password123', 'date_of_birth' => '2003-05-01',
                ]);
                $user->forceFill(['email_verified_at' => now(), 'university_id' => $u->id, 'student_verified_until' => now()->addYear()])->save();
                $user->profile()->firstOrCreate([], ['bio' => 'Student creator at '.$u->name]);
                $user->settings()->firstOrCreate([]);

                foreach (array_slice($captions, ($i - 1) * 3, 3) as [$cat, $caption]) {
                    $asset = 'demo_'.Str::random(10);
                    $video = Video::create([
                        'user_id' => $user->id, 'university_id' => $u->id, 'category_id' => $categories[$cat] ?? null,
                        'caption' => $caption, 'provider' => 'fake', 'provider_asset_id' => $asset, 'status' => 'ready',
                        'moderation_status' => 'approved', 'publish_requested' => true, 'duration_seconds' => random_int(15, 90),
                        'thumbnail_url' => 'https://picsum.photos/seed/'.$asset.'/540/960', 'width' => 1080, 'height' => 1920,
                    ]);
                    $videos->syncHashtags($video);
                    $video->forceFill(['views_count' => random_int(50, 5000), 'likes_count' => random_int(5, 800),
                        'comments_count' => random_int(0, 80), 'shares_count' => random_int(0, 60)])->save();
                    $videos->tryPublish($video->fresh());
                    $video->forceFill(['published_at' => now()->subHours(random_int(1, 120))])->save();
                }
            }
            CampusEvent::firstOrCreate(['title' => $u->short_name.' Freshers Night'], [
                'university_id' => $u->id, 'organizer_id' => User::where('university_id', $u->id)->value('id'),
                'category' => 'celebration', 'venue' => 'Main Auditorium', 'starts_at' => now()->addDays(random_int(3, 20))->setTime(18, 0),
                'status' => 'approved',
            ]);
        }

        CampusChallenge::firstOrCreate(['slug' => 'campus-comedy-cup'], [
            'title' => 'Campus Comedy Cup', 'description' => 'Make us laugh about campus life in under a minute.',
            'rules' => 'Original content only. No humiliation of real people without consent.', 'type' => 'inter_university',
            'hashtag' => 'comedycup', 'students_only' => true, 'winner_selection' => 'weighted_score',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addWeeks(3), 'status' => 'active', 'prize_description' => 'Featured creator spotlight',
        ]);

        app(FeedScorer::class)->rescore();
    }
}
