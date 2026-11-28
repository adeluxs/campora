<?php

namespace App\Services\Video;

use App\Models\Video;
use App\Support\DomainError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Cloudflare Stream: direct creator uploads + webhooks signed with "Webhook-Signature: time=..,sig1=..".
 * https://developers.cloudflare.com/stream/
 */
class CloudflareStreamProvider implements VideoProvider
{
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'cloudflare';
    }

    public function createDirectUpload(Video $video, int $maxDurationSeconds): UploadTicket
    {
        $expires = now()->addMinutes(config('campora.video.upload_session_ttl_minutes'));
        $response = Http::withToken($this->config['api_token'])
            ->post("https://api.cloudflare.com/client/v4/accounts/{$this->config['account_id']}/stream/direct_upload", [
                'maxDurationSeconds' => $maxDurationSeconds,
                'expiry' => $expires->toIso8601ZuluString(),
                'requireSignedURLs' => false,
                'meta' => ['campora_video_id' => $video->id],
            ]);

        if (! $response->successful() || ! $response->json('success')) {
            report(new \RuntimeException('Cloudflare direct upload failed: '.$response->body()));
            throw new DomainError('provider_unavailable', 'Uploads are temporarily unavailable. Please try again.', 503);
        }

        $uid = $response->json('result.uid');

        return new UploadTicket($uid, $response->json('result.uploadURL'), 'POST', $expires, $uid);
    }

    public function verifyWebhook(Request $request): bool
    {
        return SignatureVerifier::verify(
            $request->header('Webhook-Signature'), $request->getContent(), $this->config['webhook_secret'] ?? null,
            'time', 'sig1', config('video.webhook_tolerance_seconds'),
        );
    }

    public function parseWebhook(Request $request): ?ProviderEvent
    {
        $p = $request->json()->all();
        $uid = $p['uid'] ?? null;
        if (! $uid) {
            return null;
        }
        $state = $p['status']['state'] ?? null;
        $type = match ($state) {
            'ready' => ProviderEvent::READY,
            'error' => ProviderEvent::FAILED,
            'inprogress', 'queued', 'downloading' => ProviderEvent::PROCESSING,
            default => null,
        };
        if (! $type) {
            return null;
        }
        $sub = $this->config['customer_subdomain'] ?? null;

        return new ProviderEvent(
            eventId: $uid.':'.$state.':'.($p['modified'] ?? ''),
            type: $type,
            assetId: $uid,
            uploadId: $uid,
            playbackId: $uid,
            playbackUrl: $p['playback']['hls'] ?? ($sub ? "https://{$sub}/{$uid}/manifest/video.m3u8" : null),
            thumbnailUrl: $p['thumbnail'] ?? null,
            durationSeconds: isset($p['duration']) ? (float) $p['duration'] : null,
            width: $p['input']['width'] ?? null,
            height: $p['input']['height'] ?? null,
            failureReason: $p['status']['errReasonText'] ?? null,
            videoId: $p['meta']['campora_video_id'] ?? null,
        );
    }

    public function deleteAsset(string $assetId): void
    {
        Http::withToken($this->config['api_token'])
            ->delete("https://api.cloudflare.com/client/v4/accounts/{$this->config['account_id']}/stream/{$assetId}");
    }
}
