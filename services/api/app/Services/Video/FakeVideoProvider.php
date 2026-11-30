<?php

namespace App\Services\Video;

use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Local development and test provider. Uses the same signed-webhook contract as real providers
 * ("Campora-Signature: t=..,v1=..") so the lifecycle can be exercised end to end without credentials.
 */
class FakeVideoProvider implements VideoProvider
{
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'fake';
    }

    public function createDirectUpload(Video $video, int $maxDurationSeconds): UploadTicket
    {
        $id = 'fake_up_'.Str::random(16);

        return new UploadTicket($id, url('/fake-video-upload/'.$id), 'PUT', now()->addHour(), 'fake_asset_'.Str::random(16));
    }

    /** Local tus endpoint (routes/web.php) that behaves like Cloudflare's, for development and tests. */
    public function createResumableUpload(Video $video, int $sizeBytes, int $maxDurationSeconds, string $fileName): ?UploadTicket
    {
        $id = 'fake_tus_'.Str::random(16);
        cache()->put("fake-tus:{$id}", ['length' => $sizeBytes, 'offset' => 0], now()->addDay());

        return new UploadTicket($id, url('/fake-tus/'.$id), 'PATCH', now()->addHour(), 'fake_asset_'.Str::random(16), 'tus');
    }

    public function verifyWebhook(Request $request): bool
    {
        return SignatureVerifier::verify(
            $request->header('Campora-Signature'), $request->getContent(), $this->config['webhook_secret'] ?? null,
            't', 'v1', config('video.webhook_tolerance_seconds'),
        );
    }

    public function parseWebhook(Request $request): ?ProviderEvent
    {
        $p = $request->json()->all();

        return new ProviderEvent(
            eventId: $p['id'],
            type: $p['type'],
            assetId: $p['asset_id'] ?? null,
            uploadId: $p['upload_id'] ?? null,
            playbackId: $p['asset_id'] ?? null,
            playbackUrl: isset($p['asset_id']) ? 'https://example.invalid/hls/'.$p['asset_id'].'.m3u8' : null,
            thumbnailUrl: isset($p['asset_id']) ? 'https://example.invalid/thumb/'.$p['asset_id'].'.jpg' : null,
            durationSeconds: $p['duration'] ?? null,
            width: $p['width'] ?? 1080,
            height: $p['height'] ?? 1920,
            failureReason: $p['failure_reason'] ?? null,
            videoId: $p['video_id'] ?? null,
        );
    }

    public function deleteAsset(string $assetId): void {}
}
