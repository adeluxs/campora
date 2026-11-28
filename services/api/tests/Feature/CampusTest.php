<?php

namespace Tests\Feature;

use App\Models\CampusChallenge;
use App\Models\CampusEvent;
use App\Models\Role;
use App\Models\University;
use App\Models\User;
use App\Models\Video;
use App\Services\Video\VideoService;
use Tests\TestCase;

class CampusTest extends TestCase
{
    public function test_campus_page_lists_trending_creators_events_and_challenges(): void
    {
        $uni = University::factory()->create(['slug' => 'oau']);
        $student = User::factory()->student($uni)->create();
        Video::factory()->published()->create(['user_id' => $student->id, 'university_id' => $uni->id]);
        CampusEvent::create(['university_id' => $uni->id, 'organizer_id' => $student->id, 'title' => 'Faculty Week',
            'category' => 'celebration', 'starts_at' => now()->addDays(2), 'status' => 'approved']);
        CampusChallenge::create(['slug' => 'dance-off', 'title' => 'Dance off', 'description' => 'Dance', 'type' => 'dance',
            'hashtag' => 'danceoff', 'starts_at' => now()->subDay(), 'ends_at' => now()->addWeek(), 'status' => 'active']);

        $res = $this->getJson('/api/v1/universities/oau')->assertOk();
        $res->assertJsonPath('data.university.stats.verified_students', 1)
            ->assertJsonCount(1, 'data.trending')->assertJsonCount(1, 'data.creators')
            ->assertJsonCount(1, 'data.events')->assertJsonCount(1, 'data.challenges');
        $this->getJson('/api/v1/universities?q=oau')->assertOk();
    }

    public function test_campus_directory_is_members_only_and_opt_in(): void
    {
        $uni = University::factory()->create();
        $listed = User::factory()->student($uni)->create();
        $listed->settings()->update(['show_in_campus_directory' => true]);
        User::factory()->student($uni)->create(); // not opted in

        $this->actingAsUser();
        $this->getJson("/api/v1/universities/{$uni->slug}/directory")->assertForbidden();
        $this->actingAsUser(User::factory()->student($uni)->create());
        $this->getJson("/api/v1/universities/{$uni->slug}/directory")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $listed->id);
    }

    public function test_events_need_approval_before_appearing(): void
    {
        $uni = University::factory()->create();
        $this->actingAsUser();
        $id = $this->postJson('/api/v1/events', ['university_id' => $uni->id, 'title' => 'Jazz Night', 'category' => 'concert',
            'starts_at' => now()->addDays(3)->toIso8601String()])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->getJson('/api/v1/events')->assertJsonCount(0, 'data');

        // A campus ambassador scoped to another university cannot approve it.
        $amb = User::factory()->create();
        $amb->roles()->attach(Role::where('name', 'campus_ambassador')->value('id'), ['university_id' => University::factory()->create()->id]);
        $this->actingAsUser($amb);
        $this->postJson("/api/v1/admin/events/{$id}/decision", ['decision' => 'approved'])->assertStatus(403);

        $this->actingAsUser(User::factory()->withRole('admin')->create());
        $this->postJson("/api/v1/admin/events/{$id}/decision", ['decision' => 'approved'])->assertOk();
        $this->getJson('/api/v1/events')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Jazz Night');
        $this->assertSame(1, CampusEvent::find($id)->organizer->notifications()->count());
    }

    public function test_challenge_entry_rules_and_transparent_leaderboard(): void
    {
        $uni = University::factory()->create();
        $admin = $this->actingAsUser(User::factory()->withRole('admin')->create());
        $slug = $this->postJson('/api/v1/admin/challenges', [
            'title' => 'Comedy Cup', 'description' => 'Make us laugh', 'type' => 'comedy', 'hashtag' => '#ComedyCup',
            'starts_at' => now()->subHour()->toIso8601String(), 'ends_at' => now()->addWeek()->toIso8601String(),
            'status' => 'active', 'eligible_university_ids' => [$uni->id],
        ])->assertCreated()->assertJsonPath('data.hashtag', 'comedycup')->json('data.slug');

        $creator = User::factory()->creator()->create();
        $v = Video::factory()->published()->create(['user_id' => $creator->id]);
        $this->actingAsUser($creator);
        $this->postJson("/api/v1/challenges/{$slug}/entries", ['video_id' => $v->id])->assertStatus(403)->assertJsonPath('error.code', 'students_only');

        $outsider = User::factory()->student()->create();
        $ov = Video::factory()->published()->create(['user_id' => $outsider->id]);
        $this->actingAsUser($outsider);
        $this->postJson("/api/v1/challenges/{$slug}/entries", ['video_id' => $ov->id])->assertStatus(403)->assertJsonPath('error.code', 'university_ineligible');

        $student = User::factory()->student($uni)->create();
        $sv = Video::factory()->published()->create(['user_id' => $student->id, 'likes_count' => 10, 'views_count' => 50]);
        $draft = Video::factory()->create(['user_id' => $student->id]);
        $this->actingAsUser($student);
        $this->postJson("/api/v1/challenges/{$slug}/entries", ['video_id' => $draft->id])->assertStatus(409);
        $this->postJson("/api/v1/challenges/{$slug}/entries", ['video_id' => $v->id])->assertNotFound(); // not their video
        $this->postJson("/api/v1/challenges/{$slug}/entries", ['video_id' => $sv->id])->assertCreated();

        $show = $this->getJson("/api/v1/challenges/{$slug}")->assertOk();
        $show->assertJsonPath('data.leaderboard.entries.0.video.id', $sv->id)->assertJsonPath('data.universities.0.slug', $uni->slug);
        $this->assertNotEmpty($show->json('data.leaderboard.formula'));
    }

    public function test_discover_and_search(): void
    {
        $uni = University::factory()->create(['name' => 'University of Ibadan', 'short_name' => 'UI', 'slug' => 'ui']);
        $u = User::factory()->creator()->create(['username' => 'ibadan_comic']);
        $v = Video::factory()->published()->create(['user_id' => $u->id, 'caption' => 'Hostel life in Ibadan #hostellife']);
        app(VideoService::class)->syncHashtags($v);
        $this->getJson('/api/v1/discover')->assertOk()->assertJsonStructure(['data' => ['trending', 'trending_hashtags', 'new_creators', 'challenges', 'events', 'categories']]);
        $res = $this->getJson('/api/v1/search?q=ibadan')->assertOk();
        $res->assertJsonPath('data.users.0.username', 'ibadan_comic')->assertJsonPath('data.videos.0.id', $v->id)
            ->assertJsonPath('data.universities.0.slug', 'ui');
        $this->getJson('/api/v1/search?q=hostellife&type=hashtags')->assertJsonPath('data.hashtags.0.tag', 'hostellife');
        $this->getJson('/api/v1/search?q=%25%25')->assertOk(); // wildcard characters are escaped
    }

    public function test_creator_studio_overview(): void
    {
        $creator = User::factory()->creator()->create();
        $v = Video::factory()->published()->create(['user_id' => $creator->id, 'duration_seconds' => 20]);
        $this->postJson("/api/v1/videos/{$v->id}/views", ['watch_ms' => 20000, 'device_id' => 'a']);
        $this->actingAsUser($creator);
        $this->getJson('/api/v1/me/studio?days=7')->assertOk()->assertJsonPath('data.totals.views', 1)
            ->assertJsonPath('data.totals.completion_rate', 100);
    }
}
