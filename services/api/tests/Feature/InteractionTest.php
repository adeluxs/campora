<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\User;
use App\Models\Video;
use Tests\TestCase;

class InteractionTest extends TestCase
{
    public function test_like_is_idempotent_and_counts_are_consistent(): void
    {
        $video = Video::factory()->published()->create();
        $this->actingAsUser();
        $this->putJson("/api/v1/videos/{$video->id}/like")->assertOk()->assertJsonPath('data.stats.likes', 1);
        $this->putJson("/api/v1/videos/{$video->id}/like")->assertOk()->assertJsonPath('data.stats.likes', 1);
        $this->getJson("/api/v1/videos/{$video->id}")->assertJsonPath('data.viewer.liked', true);
        $this->deleteJson("/api/v1/videos/{$video->id}/like")->assertJsonPath('data.stats.likes', 0);
        $this->deleteJson("/api/v1/videos/{$video->id}/like")->assertJsonPath('data.stats.likes', 0);
        $this->assertSame(1, $video->user->fresh()->notifications()->count());
    }

    public function test_bookmarks_and_shares(): void
    {
        $video = Video::factory()->published()->create();
        $this->actingAsUser();
        $this->putJson("/api/v1/videos/{$video->id}/bookmark")->assertJsonPath('data.stats.bookmarks', 1);
        $this->getJson('/api/v1/me/bookmarks')->assertJsonPath('data.0.id', $video->id);
        $this->postJson("/api/v1/videos/{$video->id}/share", ['channel' => 'whatsapp'])->assertJsonPath('data.stats.shares', 1);
    }

    public function test_cannot_interact_with_hidden_videos(): void
    {
        $private = Video::factory()->published()->create(['visibility' => 'private']);
        $draft = Video::factory()->create();
        $this->actingAsUser();
        $this->putJson("/api/v1/videos/{$private->id}/like")->assertNotFound();
        $this->putJson("/api/v1/videos/{$draft->id}/like")->assertNotFound();
        $this->postJson("/api/v1/videos/{$draft->id}/comments", ['body' => 'hi'])->assertNotFound();
        $this->getJson("/api/v1/videos/{$private->id}")->assertNotFound();
    }

    public function test_followers_only_videos_require_follow(): void
    {
        $video = Video::factory()->published()->create(['visibility' => 'followers']);
        $this->actingAsUser();
        $this->getJson("/api/v1/videos/{$video->id}")->assertNotFound();
        $this->putJson("/api/v1/users/{$video->user->username}/follow")->assertOk();
        $this->getJson("/api/v1/videos/{$video->id}")->assertOk();
    }

    public function test_comments_threads_permissions_and_deletion(): void
    {
        $video = Video::factory()->published()->create();
        $alice = $this->actingAsUser();
        $c = $this->postJson("/api/v1/videos/{$video->id}/comments", ['body' => 'Great one!'])->assertCreated()->json('data.id');
        $reply = $this->postJson("/api/v1/videos/{$video->id}/comments", ['body' => 'Agreed', 'parent_id' => $c])->json('data.id');
        $nested = $this->postJson("/api/v1/videos/{$video->id}/comments", ['body' => 'Deeper', 'parent_id' => $reply])->json('data');
        $this->assertSame($c, $nested['parent_id'], 'replies flatten to one level');

        $this->getJson("/api/v1/videos/{$video->id}/comments")->assertJsonCount(1, 'data')->assertJsonPath('data.0.replies_count', 2);
        $this->getJson("/api/v1/videos/{$video->id}/comments?parent_id={$c}")->assertJsonCount(2, 'data');
        $this->assertSame(3, $video->fresh()->comments_count);

        $this->actingAsUser();
        $this->deleteJson("/api/v1/comments/{$c}")->assertForbidden();
        $this->actingAsUser($video->user);
        $this->deleteJson("/api/v1/comments/{$c}")->assertOk();
        $this->assertSoftDeleted('comments', ['id' => $c]);

        $video->update(['comment_permission' => 'followers']);
        $this->actingAsUser($alice);
        $this->postJson("/api/v1/videos/{$video->id}/comments", ['body' => 'hello'])->assertForbidden()
            ->assertJsonPath('error.code', 'comments_restricted');
    }

    public function test_follow_counts_self_follow_and_block_removes_follows(): void
    {
        $bob = User::factory()->create();
        $me = $this->actingAsUser();
        $this->putJson("/api/v1/users/{$me->username}/follow")->assertStatus(422);
        $this->putJson("/api/v1/users/{$bob->username}/follow")->assertOk();
        $this->putJson("/api/v1/users/{$bob->username}/follow")->assertOk()->assertJsonPath('data.changed', false);
        $this->assertSame(1, $bob->fresh()->followers_count);
        $this->getJson("/api/v1/users/{$bob->username}/followers")->assertJsonPath('data.0.username', $me->username);

        $this->putJson("/api/v1/users/{$bob->username}/block")->assertOk();
        $this->assertSame(0, $bob->fresh()->followers_count);
        $this->actingAsUser($bob);
        $this->getJson("/api/v1/users/{$me->username}")->assertNotFound();
        $this->putJson("/api/v1/users/{$me->username}/follow")->assertNotFound(); // blocked accounts appear not to exist
    }

    public function test_views_are_deduplicated_and_capture_completion(): void
    {
        $video = Video::factory()->published()->create(['duration_seconds' => 20]);
        $this->postJson("/api/v1/videos/{$video->id}/views", ['watch_ms' => 19000, 'device_id' => 'd1'])->assertStatus(202);
        $this->postJson("/api/v1/videos/{$video->id}/views", ['watch_ms' => 5000, 'device_id' => 'd1'])->assertStatus(202);
        $v = $video->fresh();
        $this->assertSame(1, $v->views_count);
        $this->assertSame(1, $v->completions_count);
    }

    public function test_private_account_hides_video_list_from_non_followers(): void
    {
        $owner = User::factory()->creator()->create();
        $owner->settings()->update(['is_private' => true]);
        Video::factory()->published()->create(['user_id' => $owner->id]);
        $this->actingAsUser();
        $this->getJson("/api/v1/users/{$owner->username}/videos")->assertJsonPath('meta.private', true)->assertJsonCount(0, 'data');
    }

    public function test_restricted_accounts_can_read_but_not_write(): void
    {
        $video = Video::factory()->published()->create();
        $this->actingAsUser(User::factory()->create(['status' => 'restricted', 'restricted_until' => now()->addDay()]));
        $this->getJson('/api/v1/feed/for-you')->assertOk();
        $this->putJson("/api/v1/videos/{$video->id}/like")->assertForbidden();
        $this->postJson("/api/v1/videos/{$video->id}/comments", ['body' => 'x'])->assertForbidden();
    }

    public function test_notifications_list_and_mark_read(): void
    {
        $video = Video::factory()->published()->create();
        $this->actingAsUser();
        $this->postJson("/api/v1/videos/{$video->id}/comments", ['body' => 'Nice'])->assertCreated();
        $this->actingAsUser($video->user);
        $this->getJson('/api/v1/notifications')->assertJsonPath('data.0.kind', 'video_commented')->assertJsonPath('meta.unread', 1);
        $this->postJson('/api/v1/notifications/read')->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 0);
        $this->assertSame(1, Comment::count());
    }

    public function test_private_account_videos_reach_only_followers(): void
    {
        $owner = User::factory()->creator()->create();
        $owner->settings()->update(['is_private' => true]);
        $video = Video::factory()->published()->create(['user_id' => $owner->id]);

        $this->getJson("/api/v1/videos/{$video->id}")->assertNotFound();
        $this->getJson('/api/v1/feed/for-you')->assertJsonCount(0, 'data');

        $fan = $this->actingAsUser();
        $this->getJson("/api/v1/videos/{$video->id}")->assertNotFound();
        $this->getJson('/api/v1/search?q='.urlencode(substr($video->caption, 0, 6)).'&type=videos')->assertJsonCount(0, 'data.videos');
        \DB::table('follows')->insert(['follower_id' => $fan->id, 'followee_id' => $owner->id]);
        $this->getJson("/api/v1/videos/{$video->id}")->assertOk();
        $this->getJson('/api/v1/feed/for-you')->assertJsonPath('data.0.id', $video->id);
    }

    public function test_profile_urls_must_be_https(): void
    {
        $this->actingAsUser();
        $this->patchJson('/api/v1/me/profile', ['avatar_url' => 'http://tracker.example/p.gif'])->assertStatus(422);
        $this->patchJson('/api/v1/me/profile', ['avatar_url' => 'javascript:alert(1)'])->assertStatus(422);
        $this->patchJson('/api/v1/me/profile', ['avatar_url' => 'https://cdn.example/a.jpg'])->assertOk();
    }
}
