<?php

namespace App\Services\Video;

use App\Models\Video;
use Illuminate\Http\Request;

/** Abstraction over managed video services. Large files never pass through Laravel. */
interface VideoProvider
{
    public function name(): string;

    /** Create a short-lived direct-upload URL the client uploads to. */
    public function createDirectUpload(Video $video, int $maxDurationSeconds): UploadTicket;

    /**
     * Create a resumable (tus 1.0) upload. Returns null when the provider has no resumable support, in which case
     * the caller falls back to createDirectUpload(). The returned URL accepts HEAD (current offset) and PATCH
     * (append bytes) directly from the client, so a dropped connection resumes where it stopped.
     */
    public function createResumableUpload(Video $video, int $sizeBytes, int $maxDurationSeconds, string $fileName): ?UploadTicket;

    /** Verify the webhook signature and timestamp. Must be constant-time and reject stale timestamps. */
    public function verifyWebhook(Request $request): bool;

    /** Normalise a verified webhook into a provider-neutral event. Returns null for events we do not act on. */
    public function parseWebhook(Request $request): ?ProviderEvent;

    public function deleteAsset(string $assetId): void;
}
