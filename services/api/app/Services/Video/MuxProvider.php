<?php

namespace App\Services\Video;

use App\Models\Video;
use App\Support\DomainError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Mux Video: direct uploads (PUT) + webhooks signed with "Mux-Signature: t=..,v1=..".
 * https://docs.mux.com/
 */
class MuxProvider implements VideoProvider
{
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'mux';
    }

    public function createDirectUpload(Video $video, int $maxDurationSeconds): UploadTicket
    {
        $ttl = config('campora.video.upload_session_ttl_minutes');
        $response = Http::withBasicAuth($this->config['token_id'], $this->config['token_secret'])
            ->post('https://api.mux.com/video/v1/uploads', [
                'cors_origin' => $this->config['cors_origin'] ?? '*',
                'timeout' => $ttl * 60,
                'new_asset_settings' => [
                    'playback_policy' => ['public'],
                    'passthrough' => $video->id,
                    'video_quality' => 'basic',
                    'max_resolution_tier' => '1080p',
                ],
            ]);

        if (! $response->successful()) {
            report(new \RuntimeException('Mux direct upload failed: '.$response->body()));
            throw new DomainError('provider_unavailable', 'Uploads are temporarily unavailable. Please try again.', 503);
        }

        return new UploadTicket($response->json('data.id'), $response->json('data.url'), 'PUT', now()->addMinutes($ttl));
    }

    /** Mux direct uploads resume via Content-Range chunked PUTs (UpChunk), not tus; use the single-URL flow. */
    public function createResumableUpload(Video $video, int $sizeBytes, int $maxDurationSeconds, string $fileName): ?UploadTicket
    {
        return null;
    }

    public function verifyWebhook(Request $request): bool
    {
        return SignatureVerifier::verify(
            $request->header('Mux-Signature'), $request->getContent(), $this->config['webhook_secret'] ?? null,
            't', 'v1', config('video.webhook_tolerance_seconds'),
        );
    }

    public function parseWebhook(Request $request): ?ProviderEvent
    {
        $p = $request->json()->all();
        $data = $p['data'] ?? [];
        $type = match ($p['type'] ?? null) {
            'video.asset.ready' => ProviderEvent::READY,
            'video.asset.errored' => ProviderEvent::FAILED,
            'video.asset.created', 'video.upload.asset_created' => ProviderEvent::ASSET_CREATED,
            default => null,
        };
        if (! $type || empty($p['id'])) {
            return null;
        }
        $isUpload = ($p['type'] ?? '') === 'video.upload.asset_created';
        $playbackId = $data['playback_ids'][0]['id'] ?? null;
        $track = collect($data['tracks'] ?? [])->firstWhere('type', 'video');

        return new ProviderEvent(
            eventId: $p['id'],
            type: $type,
            assetId: $isUpload ? ($data['asset_id'] ?? null) : ($data['id'] ?? null),
            uploadId: $isUpload ? ($data['id'] ?? null) : ($data['upload_id'] ?? null),
            playbackId: $playbackId,
            playbackUrl: $playbackId ? "https://stream.mux.com/{$playbackId}.m3u8" : null,
            thumbnailUrl: $playbackId ? "https://image.mux.com/{$playbackId}/thumbnail.webp?time=1" : null,
            durationSeconds: isset($data['duration']) ? (float) $data['duration'] : null,
            width: $track['max_width'] ?? null,
            height: $track['max_height'] ?? null,
            failureReason: isset($data['errors']) ? implode('; ', (array) ($data['errors']['messages'] ?? [])) : null,
            videoId: $data['passthrough'] ?? null,
        );
    }

    public function deleteAsset(string $assetId): void
    {
        Http::withBasicAuth($this->config['token_id'], $this->config['token_secret'])
            ->delete("https://api.mux.com/video/v1/assets/{$assetId}");
    }
}
