<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\Video;
use App\Services\Push\FcmClient;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PushAndResumableUploadTest extends TestCase
{
    private function fakeFirebase(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        config(['services.fcm.credentials' => json_encode([
            'project_id' => 'campora-test', 'client_email' => 'push@campora-test.iam.gserviceaccount.com',
            'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token',
        ])]);
    }

    public function test_activity_queues_push_only_when_configured_and_device_registered(): void
    {
        Queue::fake();
        $video = Video::factory()->published()->create();
        $this->actingAsUser();
        $this->putJson("/api/v1/videos/{$video->id}/like");
        Queue::assertNothingPushed(); // Firebase not configured

        $this->fakeFirebase();
        PushSubscription::create(['user_id' => $video->user_id, 'platform' => 'android', 'token' => 'tok-1']);
        $this->actingAsUser();
        $this->putJson("/api/v1/videos/{$video->id}/like");
        Queue::assertPushed(SendPushNotification::class, fn ($job) => $job->userId === $video->user_id && $job->title === 'New like');

        // Users can switch push off.
        Queue::fake();
        $video->user->settings()->update(['notification_preferences' => ['push' => false]]);
        $this->actingAsUser();
        $this->putJson("/api/v1/videos/{$video->id}/like");
        Queue::assertNothingPushed();
    }

    public function test_fcm_client_signs_jwt_sends_and_prunes_dead_tokens(): void
    {
        $this->fakeFirebase();
        $user = User::factory()->create();
        PushSubscription::create(['user_id' => $user->id, 'platform' => 'android', 'token' => 'good']);
        PushSubscription::create(['user_id' => $user->id, 'platform' => 'ios', 'token' => 'dead']);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => function (HttpRequest $req) {
                return $req['message']['token'] === 'dead'
                    ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                    : Http::response(['name' => 'projects/campora-test/messages/1']);
            },
        ]);

        $this->assertSame(1, app(FcmClient::class)->sendToUser($user->id, 'Hi', 'There', ['video_id' => 'abc']));
        $this->assertEquals(['good'], PushSubscription::pluck('token')->all());
        Http::assertSent(function (HttpRequest $req) {
            if (! str_contains($req->url(), 'oauth2')) {
                return false;
            }
            [$h, $p, $sig] = explode('.', $req['assertion']);
            $claims = json_decode(base64_decode(strtr($p, '-_', '+/')), true);

            return $claims['scope'] === 'https://www.googleapis.com/auth/firebase.messaging' && strlen($sig) > 100;
        });
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'projects/campora-test/messages:send')
            && $r->hasHeader('Authorization', 'Bearer ya29.test'));
    }

    public function test_fake_tus_upload_resumes_after_interruption_and_publishes(): void
    {
        $this->actingAsUser(User::factory()->creator()->create());
        $data = $this->postJson('/api/v1/videos/upload-sessions', [
            'file_name' => 'clip.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 10, 'duration_seconds' => 30, 'resumable' => true,
        ])->assertCreated()->json('data');
        $this->assertSame('tus', $data['upload']['protocol']);
        $path = parse_url($data['upload']['url'], PHP_URL_PATH);
        $tus = ['Tus-Resumable' => '1.0.0', 'Content-Type' => 'application/offset+octet-stream'];

        // First chunk, then the "connection drops".
        $this->call('PATCH', $path, [], [], [], $this->server($tus + ['Upload-Offset' => '0']), 'abcd')
            ->assertNoContent()->assertHeader('Upload-Offset', '4');
        // A stale retry from offset 0 is refused; the client asks where to resume.
        $this->call('PATCH', $path, [], [], [], $this->server($tus + ['Upload-Offset' => '0']), 'abcd')->assertStatus(409);
        $this->call('HEAD', $path)->assertOk()->assertHeader('Upload-Offset', '4')->assertHeader('Upload-Length', '10');

        $this->postJson("/api/v1/videos/{$data['video_id']}/publish");
        $this->call('PATCH', $path, [], [], [], $this->server($tus + ['Upload-Offset' => '4']), 'efghij')
            ->assertNoContent()->assertHeader('Upload-Offset', '10');
        $this->assertSame('published', Video::find($data['video_id'])->status->value);
    }

    public function test_cloudflare_tus_creation_request(): void
    {
        config(['video.provider' => 'cloudflare', 'video.providers.cloudflare.account_id' => 'acc', 'video.providers.cloudflare.api_token' => 'tok']);
        Http::fake(['api.cloudflare.com/*' => Http::response('', 201, [
            'Location' => 'https://upload.cloudflarestream.com/tus/xyz?tusv2=true', 'stream-media-id' => 'uid123',
        ])]);
        $this->actingAsUser(User::factory()->creator()->create());
        $data = $this->postJson('/api/v1/videos/upload-sessions', [
            'file_name' => 'clip.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 5_000_000, 'resumable' => true,
        ])->assertCreated()->json('data');

        $this->assertSame('https://upload.cloudflarestream.com/tus/xyz?tusv2=true', $data['upload']['url']);
        $this->assertSame('tus', $data['upload']['protocol']);
        $this->assertSame('uid123', Video::find($data['video_id'])->provider_asset_id);
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/accounts/acc/stream?direct_user=true')
            && $r->header('Upload-Length')[0] === '5000000'
            && str_contains($r->header('Upload-Metadata')[0], 'maxDurationSeconds '.base64_encode('180'))
            && $r->hasHeader('Authorization', 'Bearer tok'));
    }

    private function server(array $headers): array
    {
        $out = [];
        foreach ($headers as $k => $v) {
            $key = strtoupper(str_replace('-', '_', $k));
            $out[$key === 'CONTENT_TYPE' ? $key : 'HTTP_'.$key] = $v;
        }

        return $out;
    }
}
