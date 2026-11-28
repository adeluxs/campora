<?php

namespace Tests\Feature;

use App\Models\University;
use App\Models\User;
use App\Models\Video;
use App\Services\Feed\FeedScorer;
use Tests\TestCase;

class FeedTest extends TestCase
{
    public function test_for_you_paginates_without_duplicates_and_limits_creator_repetition(): void
    {
        $creators = User::factory()->creator()->count(6)->create();
        foreach ($creators as $c) {
            Video::factory()->published()->count(4)->create(['user_id' => $c->id]);
        }
        app(FeedScorer::class)->rescore();

        $seen = [];
        $cursor = null;
        $pages = 0;
        do {
            $res = $this->getJson('/api/v1/feed/for-you?limit=5'.($cursor ? '&cursor='.urlencode($cursor) : ''))->assertOk();
            $ids = collect($res->json('data'))->pluck('id');
            $perCreator = collect($res->json('data'))->countBy('creator.id');
            $this->assertLessThanOrEqual(2, $perCreator->max() ?? 0);
            $this->assertEmpty(array_intersect($seen, $ids->all()), 'duplicate across pages');
            $seen = array_merge($seen, $ids->all());
            $cursor = $res->json('meta.next_cursor');
        } while ($cursor && ++$pages < 20);

        $this->assertGreaterThanOrEqual(12, count($seen));
    }

    public function test_tampered_cursor_is_rejected(): void
    {
        $this->getJson('/api/v1/feed/for-you?cursor=abc')->assertStatus(400)->assertJsonPath('error.code', 'invalid_cursor');
    }

    public function test_feed_excludes_blocked_muted_private_unapproved_and_not_interested(): void
    {
        $viewer = User::factory()->create();
        $blocked = User::factory()->creator()->create();
        $blocker = User::factory()->creator()->create();
        $muted = User::factory()->creator()->create();
        $ok = Video::factory()->published()->create();
        Video::factory()->published()->create(['user_id' => $blocked->id]);
        Video::factory()->published()->create(['user_id' => $blocker->id]);
        Video::factory()->published()->create(['user_id' => $muted->id]);
        Video::factory()->published()->create(['visibility' => 'private']);
        Video::factory()->published()->create(['moderation_status' => 'flagged']);
        $meh = Video::factory()->published()->create();
        Video::factory()->published()->create(['user_id' => User::factory()->creator()->create(['status' => 'suspended'])->id]);

        $this->actingAsUser($viewer);
        $this->putJson("/api/v1/users/{$blocked->username}/block")->assertOk();
        $this->putJson("/api/v1/users/{$muted->username}/mute")->assertOk();
        \DB::table('blocks')->insert(['blocker_id' => $blocker->id, 'blocked_id' => $viewer->id]);
        $this->postJson("/api/v1/videos/{$meh->id}/not-interested")->assertOk();

        $ids = collect($this->getJson('/api/v1/feed/for-you?limit=30')->json('data'))->pluck('id');
        $this->assertEquals([$ok->id], $ids->all());
    }

    public function test_following_feed_and_own_university_boost(): void
    {
        $uni = University::factory()->create();
        $viewer = User::factory()->student($uni)->create();
        $friend = User::factory()->creator()->create();
        $stranger = User::factory()->creator()->create();
        $fv = Video::factory()->published()->create(['user_id' => $friend->id]);
        Video::factory()->published()->create(['user_id' => $stranger->id]);
        $campus = Video::factory()->published()->create(['university_id' => $uni->id, 'published_at' => now()->subDays(3)]);
        app(FeedScorer::class)->rescore();

        $this->actingAsUser($viewer);
        $this->putJson("/api/v1/users/{$friend->username}/follow")->assertOk();
        $this->assertEquals([$fv->id], collect($this->getJson('/api/v1/feed/following')->json('data'))->pluck('id')->all());
        $this->assertSame($campus->id, $this->getJson('/api/v1/feed/for-you')->json('data.0.id'));
        $this->getJson("/api/v1/universities/{$uni->slug}/feed")->assertOk()->assertJsonPath('data.0.id', $campus->id);
    }

    public function test_engagement_quality_beats_raw_views(): void
    {
        $viral = Video::factory()->published()->create(['views_count' => 10000, 'likes_count' => 20, 'published_at' => now()->subHour()]);
        $loved = Video::factory()->published()->create(['views_count' => 200, 'likes_count' => 120, 'shares_count' => 30,
            'completions_count' => 150, 'watch_ms_total' => 200 * 28000, 'published_at' => now()->subHour()]);
        app(FeedScorer::class)->rescore();
        $this->assertGreaterThan($viral->fresh()->rank_score, $loved->fresh()->rank_score);
    }
}
