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

    /** Verify the webhook signature and timestamp. Must be constant-time and reject stale timestamps. */
    public function verifyWebhook(Request $request): bool;

    /** Normalise a verified webhook into a provider-neutral event. Returns null for events we do not act on. */
    public function parseWebhook(Request $request): ?ProviderEvent;

    public function deleteAsset(string $assetId): void;
}
