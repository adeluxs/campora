<?php

namespace Tests\Feature;

use App\Models\University;
use App\Models\User;
use App\Models\Video;
use App\Models\WebhookEvent;
use App\Services\Video\SignatureVerifier;
use App\Services\Video\VideoProviderManager;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class VideoLifecycleTest extends TestCase
{
    private function startUpload(array $over = []): array
    {
        return $this->postJson('/api/v1/videos/upload-sessions', array_merge([
            'file_name' => 'clip.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 5_000_000, 'duration_seconds' => 30,
        ], $over))->assertCreated()->json('data');
    }

    private function ready(Video $video, array $over = []): TestResponse
    {
        return $this->fakeWebhook(array_merge([
            'id' => 'evt_'.uniqid(), 'type' => 'ready', 'asset_id' => $video->provider_asset_id, 'video_id' => $video->id, 'duration' => 30,
        ], $over));
    }

    public function test_viewers_cannot_upload_but_creators_and_students_can(): void
    {
        $this->actingAsUser();
        $this->postJson('/api/v1/videos/upload-sessions', ['file_name' => 'a.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 10])
            ->assertStatus(403)->assertJsonPath('error.code', 'not_eligible_to_publish');

        $this->actingAsUser(User::factory()->creator()->create());
        $data = $this->startUpload();
        $this->assertStringStartsWith('http', $data['upload']['url']);
        $this->assertSame('fake', $data['upload']['provider']);

        $this->actingAsUser(User::factory()->student()->create());
        $this->startUpload();
    }

    public function test_upload_validation_limits(): void
    {
        $this->actingAsUser(User::factory()->creator()->create());
        $this->postJson('/api/v1/videos/upload-sessions', ['file_name' => 'a.avi', 'mime_type' => 'video/x-msvideo', 'size_bytes' => 10])->assertStatus(422);
        $this->postJson('/api/v1/videos/upload-sessions', ['file_name' => 'a.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 999 * 1024 * 1024])
            ->assertJsonPath('error.code', 'file_too_large');
        $this->postJson('/api/v1/videos/upload-sessions', ['file_name' => 'a.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 10, 'duration_seconds' => 5])
            ->assertJsonPath('error.code', 'invalid_duration');
    }

    public function test_full_lifecycle_upload_webhook_publish_feed(): void
    {
        $creator = $this->actingAsUser(User::factory()->creator()->create());
        $id = $this->startUpload()['video_id'];
        $this->patchJson("/api/v1/videos/{$id}", ['caption' => 'Freshers week vibes #UNILAG #freshers', 'category_id' => 1])
            ->assertOk()->assertJsonPath('data.hashtags', ['unilag', 'freshers']);
        $this->postJson("/api/v1/videos/{$id}/uploaded")->assertOk()->assertJsonPath('data.status', 'processing');
        $this->postJson("/api/v1/videos/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'processing');

        // Not visible to others until processed and approved.
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/videos/{$id}")->assertNotFound();

        $this->ready(Video::find($id))->assertOk()->assertJsonPath('status', 'processed');
        $video = Video::find($id);
        $this->assertSame('published', $video->status->value);
        $this->assertSame('approved', $video->moderation_status->value);
        $this->assertNotNull($video->playback_url);
        $this->assertSame(1, $creator->fresh()->videos_count);

        $this->getJson("/api/v1/videos/{$id}")->assertOk()->assertJsonMissingPath('data.status');
        $this->getJson('/api/v1/feed/for-you')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/api/v1/hashtags/freshers')->assertOk()->assertJsonPath('data.0.id', $id);
    }

    public function test_ready_before_publish_request_waits_for_creator(): void
    {
        $this->actingAsUser(User::factory()->creator()->create());
        $id = $this->startUpload()['video_id'];
        $this->ready(Video::find($id));
        $this->assertSame('ready', Video::find($id)->status->value);
        $this->postJson("/api/v1/videos/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_webhook_rejects_bad_signature_stale_timestamp_and_is_idempotent(): void
    {
        $this->actingAsUser(User::factory()->creator()->create());
        $video = Video::find($this->startUpload()['video_id']);
        $payload = ['id' => 'evt_1', 'type' => 'ready', 'asset_id' => $video->provider_asset_id, 'duration' => 30];

        $this->fakeWebhook($payload, 'wrong-secret')->assertStatus(401)->assertJsonPath('error.code', 'invalid_signature');
        $this->fakeWebhook($payload, null, time() - 3600)->assertStatus(401);
        $this->call('POST', '/api/v1/webhooks/video/fake', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($payload))->assertStatus(401);
        $this->assertSame('awaiting_upload', $video->fresh()->status->value);

        $this->fakeWebhook($payload)->assertJsonPath('status', 'processed');
        $this->fakeWebhook($payload)->assertJsonPath('status', 'duplicate');
        $this->assertSame(1, WebhookEvent::count());
    }

    public function test_out_of_range_duration_and_provider_failure_mark_video_failed(): void
    {
        $this->actingAsUser(User::factory()->creator()->create());
        $a = Video::find($this->startUpload()['video_id']);
        $this->ready($a, ['duration' => 600]);
        $this->assertSame('failed', $a->fresh()->status->value);

        $b = Video::find($this->startUpload()['video_id']);
        $this->fakeWebhook(['id' => 'evt_f', 'type' => 'failed', 'asset_id' => $b->provider_asset_id, 'failure_reason' => 'codec']);
        $this->assertSame('failed', $b->fresh()->status->value);
        $this->postJson("/api/v1/videos/{$b->id}/publish")->assertStatus(409);
    }

    public function test_flag_terms_hold_video_for_human_review(): void
    {
        config(['campora.moderation.flag_terms' => ['leaked']]);
        $this->actingAsUser(User::factory()->creator()->create());
        $id = $this->startUpload()['video_id'];
        $this->patchJson("/api/v1/videos/{$id}", ['caption' => 'leaked exam questions']);
        $this->postJson("/api/v1/videos/{$id}/publish");
        $this->ready(Video::find($id));

        $video = Video::find($id);
        $this->assertSame('flagged', $video->moderation_status->value);
        $this->assertSame('ready', $video->status->value);
        $this->getJson('/api/v1/feed/for-you')->assertJsonCount(0, 'data');

        $this->actingAsUser(User::factory()->withRole('moderator')->create());
        $this->getJson('/api/v1/admin/videos')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->postJson("/api/v1/admin/videos/{$id}/approve")->assertOk();
        $this->assertSame('published', $video->fresh()->status->value);
    }

    public function test_only_verified_students_can_tag_their_own_campus(): void
    {
        $uni = University::factory()->create();
        $other = University::factory()->create();
        $this->actingAsUser(User::factory()->creator()->create());
        $id = $this->startUpload()['video_id'];
        $this->patchJson("/api/v1/videos/{$id}", ['university_id' => $uni->id])->assertStatus(403);

        $this->actingAsUser(User::factory()->student($uni)->create());
        $id = $this->startUpload()['video_id'];
        $this->patchJson("/api/v1/videos/{$id}", ['university_id' => $other->id])->assertStatus(403);
        $this->patchJson("/api/v1/videos/{$id}", ['university_id' => $uni->id])->assertOk()->assertJsonPath('data.university.id', $uni->id);
    }

    public function test_users_cannot_modify_other_creators_videos(): void
    {
        $video = Video::factory()->published()->create();
        $this->actingAsUser(User::factory()->creator()->create());
        $this->patchJson("/api/v1/videos/{$video->id}", ['caption' => 'hijack'])->assertNotFound();
        $this->deleteJson("/api/v1/videos/{$video->id}")->assertNotFound();
        $this->postJson("/api/v1/videos/{$video->id}/publish")->assertNotFound();
    }

    public function test_invalid_uuid_route_returns_404_not_500(): void
    {
        $this->getJson('/api/v1/videos/not-a-uuid')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    public function test_cloudflare_and_mux_signature_verification(): void
    {
        config(['video.providers.cloudflare.webhook_secret' => 'cf', 'video.providers.mux.webhook_secret' => 'mx']);
        $body = '{"uid":"abc","status":{"state":"ready"},"duration":20}';
        $cf = Request::create('/', 'POST', [], [], [], ['HTTP_WEBHOOK_SIGNATURE' => SignatureVerifier::sign($body, 'cf', time(), 'time', 'sig1'), 'CONTENT_TYPE' => 'application/json'], $body);
        $manager = app(VideoProviderManager::class);
        $this->assertTrue($manager->driver('cloudflare')->verifyWebhook($cf));
        $event = $manager->driver('cloudflare')->parseWebhook($cf);
        $this->assertSame('ready', $event->type);
        $this->assertSame('abc', $event->assetId);

        $mbody = '{"id":"e1","type":"video.asset.ready","data":{"id":"as1","passthrough":"v1","duration":12.5,"playback_ids":[{"id":"pb1"}]}}';
        $mux = Request::create('/', 'POST', [], [], [], ['HTTP_MUX_SIGNATURE' => SignatureVerifier::sign($mbody, 'mx', time(), 't', 'v1'), 'CONTENT_TYPE' => 'application/json'], $mbody);
        $this->assertTrue($manager->driver('mux')->verifyWebhook($mux));
        $this->assertFalse($manager->driver('mux')->verifyWebhook($cf));
        $e = $manager->driver('mux')->parseWebhook($mux);
        $this->assertSame('https://stream.mux.com/pb1.m3u8', $e->playbackUrl);
        $this->assertSame('v1', $e->videoId);
    }
}
