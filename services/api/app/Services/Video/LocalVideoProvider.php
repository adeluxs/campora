<?php

namespace App\Services\Video;

use App\Models\Video;
use App\Support\DomainError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores and serves videos from our own server. Clients upload with tus (resumable) to
 * /api/v1/uploads/{token}; when the last byte arrives a queued job converts the file with ffmpeg
 * (see App\Jobs\TranscodeVideo). There are no external webhooks.
 */
class LocalVideoProvider implements VideoProvider
{
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'local';
    }

    public function createResumableUpload(Video $video, int $sizeBytes, int $maxDurationSeconds, string $fileName): ?UploadTicket
    {
        $this->assertDiskSpace($sizeBytes);
        $token = Str::random(48); // capability token: knowing it is what authorises the upload

        return new UploadTicket(
            uploadId: $token,
            uploadUrl: url('/api/v1/uploads/'.$token),
            method: 'PATCH',
            expiresAt: now()->addMinutes($this->config['upload_ttl_minutes']),
            assetId: 'local_'.$video->id,
            protocol: 'tus',
        );
    }

    /** Local uploads are always resumable; older clients that ask for a single upload get the tus URL too. */
    public function createDirectUpload(Video $video, int $maxDurationSeconds): UploadTicket
    {
        return $this->createResumableUpload($video, 0, $maxDurationSeconds, 'video');
    }

    public function verifyWebhook(Request $request): bool
    {
        return false;
    }

    public function parseWebhook(Request $request): ?ProviderEvent
    {
        return null;
    }

    public function deleteAsset(string $assetId): void
    {
        $videoId = Str::after($assetId, 'local_');
        if (Str::isUuid($videoId)) {
            Storage::disk($this->config['media_disk'])->deleteDirectory($this->config['media_dir'].'/'.$videoId);
            @unlink($this->incomingPath($videoId));
        }
    }

    public function incomingPath(string $videoId): string
    {
        return rtrim($this->config['incoming_path'], '/').'/'.$videoId.'.part';
    }

    public function mediaUrl(string $videoId, string $file): string
    {
        return $this->config['media_url'].'/'.$this->config['media_dir'].'/'.$videoId.'/'.$file;
    }

    private function assertDiskSpace(int $incomingBytes): void
    {
        $dir = $this->config['incoming_path'];
        if (! is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $free = @disk_free_space($dir);
        $reserve = $this->config['min_free_disk_gb'] * 1024 ** 3;
        // Converted renditions take roughly as much space again as the upload.
        if ($free !== false && $free - 2 * $incomingBytes < $reserve) {
            report(new \RuntimeException('Video storage is almost full: '.round($free / 1024 ** 3, 1).' GB free'));
            throw new DomainError('storage_full', 'Uploads are paused for maintenance. Please try again later.', 507);
        }
    }
}
