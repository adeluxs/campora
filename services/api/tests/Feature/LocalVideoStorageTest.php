<?php

namespace Tests\Feature;

use App\Jobs\TranscodeVideo;
use App\Models\User;
use App\Models\Video;
use App\Services\Video\VideoProviderManager;
use App\Services\Video\VideoService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class LocalVideoStorageTest extends TestCase
{
    private string $incoming;

    protected function setUp(): void
    {
        parent::setUp();
        $this->incoming = sys_get_temp_dir().'/campora-uploads-'.uniqid();
        config([
            'video.provider' => 'local',
            'video.providers.local.incoming_path' => $this->incoming,
            'video.providers.local.media_url' => 'https://api.test/storage',
            'video.providers.local.min_free_disk_gb' => 0,
        ]);
        app()->forgetInstance(VideoProviderManager::class);
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->incoming.'/*') ?: []);
        @rmdir($this->incoming);
        parent::tearDown();
    }

    private function startUpload(int $size): array
    {
        $this->actingAsUser(User::factory()->creator()->create());

        return $this->postJson('/api/v1/videos/upload-sessions', [
            'file_name' => 'clip.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => $size, 'duration_seconds' => 20, 'resumable' => true,
        ])->assertCreated()->json('data');
    }

    private function tusPatch(string $path, int $offset, string $bytes)
    {
        return $this->call('PATCH', $path, [], [], [], [
            'CONTENT_TYPE' => 'application/offset+octet-stream', 'HTTP_TUS_RESUMABLE' => '1.0.0',
            'HTTP_UPLOAD_OFFSET' => (string) $offset, 'CONTENT_LENGTH' => (string) strlen($bytes),
        ], $bytes);
    }

    public function test_resumable_upload_to_own_server_queues_conversion(): void
    {
        Queue::fake();
        $data = $this->startUpload(10);
        $this->assertSame('tus', $data['upload']['protocol']);
        $this->assertSame('local', $data['upload']['provider']);
        $path = parse_url($data['upload']['url'], PHP_URL_PATH);
        $this->assertMatchesRegularExpression('#^/api/v1/uploads/[A-Za-z0-9]{48}$#', $path);

        $this->call('HEAD', $path)->assertOk()->assertHeader('Upload-Offset', '0')->assertHeader('Upload-Length', '10');
        $this->tusPatch($path, 0, 'abcd')->assertNoContent()->assertHeader('Upload-Offset', '4');
        // Connection dropped and the client retried from a stale offset: told where to resume.
        $this->tusPatch($path, 0, 'abcd')->assertStatus(409)->assertHeader('Upload-Offset', '4');
        // Cannot send more than was declared.
        $this->tusPatch($path, 4, 'efghijklmnop')->assertStatus(413);
        $this->call('HEAD', $path)->assertHeader('Upload-Offset', '4');

        $this->tusPatch($path, 4, 'efghij')->assertNoContent()->assertHeader('Upload-Offset', '10');
        $this->assertSame('processing', Video::find($data['video_id'])->status->value);
        Queue::assertPushedOn('video', TranscodeVideo::class, fn ($job) => $job->videoId === $data['video_id']);
        $this->assertSame('abcdefghij', file_get_contents($this->incoming.'/'.$data['video_id'].'.part'));
    }

    public function test_unknown_or_malformed_tokens_are_rejected(): void
    {
        $this->call('HEAD', '/api/v1/uploads/'.str_repeat('a', 48))->assertNotFound();
        $this->call('HEAD', '/api/v1/uploads/short')->assertNotFound();
        $this->tusPatch('/api/v1/uploads/'.str_repeat('b', 48), 0, 'x')->assertNotFound();
    }

    public function test_storage_full_stops_new_uploads(): void
    {
        config(['video.providers.local.min_free_disk_gb' => 1_000_000]);
        app()->forgetInstance(VideoProviderManager::class);
        $this->actingAsUser(User::factory()->creator()->create());
        $this->postJson('/api/v1/videos/upload-sessions', [
            'file_name' => 'a.mp4', 'mime_type' => 'video/mp4', 'size_bytes' => 100, 'resumable' => true,
        ])->assertStatus(507)->assertJsonPath('error.code', 'storage_full');
    }

    public function test_ffmpeg_converts_to_hls_and_publishes(): void
    {
        $this->requiresFfmpeg();
        $data = $this->startUpload(1);
        $source = $this->makeVideo(16);
        @mkdir($this->incoming, 0777, true);
        copy($source, $this->incoming.'/'.$data['video_id'].'.part');
        $this->postJson("/api/v1/videos/{$data['video_id']}/publish");

        (new TranscodeVideo($data['video_id']))->handle(app(VideoService::class), app(VideoProviderManager::class));

        $video = Video::find($data['video_id']);
        $this->assertSame('published', $video->status->value);
        $this->assertSame("https://api.test/storage/videos/{$video->id}/master.m3u8", $video->playback_url);
        $this->assertEqualsWithDelta(16, $video->duration_seconds, 0.6);
        $this->assertSame([360, 640], [$video->width, $video->height]);
        $disk = Storage::disk('public');
        $master = $disk->get("videos/{$video->id}/master.m3u8");
        $this->assertStringContainsString('low/index.m3u8', $master);
        $this->assertStringContainsString('high/index.m3u8', $master);
        $this->assertNotEmpty($disk->files("videos/{$video->id}/low"));
        $this->assertTrue($disk->exists("videos/{$video->id}/thumb.jpg"));
        $this->assertFileDoesNotExist($this->incoming.'/'.$video->id.'.part');

        // Deleting the video removes its files.
        $this->deleteJson("/api/v1/videos/{$video->id}")->assertOk();
        $this->assertFalse($disk->exists("videos/{$video->id}/master.m3u8"));
    }

    public function test_too_short_or_non_video_files_fail_with_a_reason(): void
    {
        $this->requiresFfmpeg();
        $data = $this->startUpload(1);
        @mkdir($this->incoming, 0777, true);
        copy($this->makeVideo(5), $this->incoming.'/'.$data['video_id'].'.part');
        (new TranscodeVideo($data['video_id']))->handle(app(VideoService::class), app(VideoProviderManager::class));
        $this->assertSame('failed', Video::find($data['video_id'])->status->value);
        $this->assertStringContainsString('between 15 seconds', Video::find($data['video_id'])->failure_reason);

        $other = $this->startUpload(1);
        file_put_contents($this->incoming.'/'.$other['video_id'].'.part', 'not a video at all');
        (new TranscodeVideo($other['video_id']))->handle(app(VideoService::class), app(VideoProviderManager::class));
        $this->assertSame('failed', Video::find($other['video_id'])->status->value);
    }

    private function requiresFfmpeg(): void
    {
        if ((new Process(['ffmpeg', '-version']))->run() !== 0) {
            $this->markTestSkipped('ffmpeg is not installed');
        }
    }

    /** A small portrait test clip with audio. */
    private function makeVideo(int $seconds): string
    {
        $path = sys_get_temp_dir().'/campora-test-'.$seconds.'.mp4';
        if (! is_file($path)) {
            (new Process(['ffmpeg', '-y', '-v', 'error', '-f', 'lavfi', '-i', "testsrc=size=360x640:rate=24:duration={$seconds}",
                '-f', 'lavfi', '-i', "sine=frequency=440:duration={$seconds}", '-c:v', 'libx264', '-preset', 'ultrafast',
                '-c:a', 'aac', '-shortest', $path]))->setTimeout(120)->mustRun();
        }

        return $path;
    }
}
