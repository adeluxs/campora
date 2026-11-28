<?php

namespace App\Services\Video;

final class ProviderEvent
{
    public const READY = 'ready';

    public const PROCESSING = 'processing';

    public const FAILED = 'failed';

    public const ASSET_CREATED = 'asset_created';

    public function __construct(
        public readonly string $eventId,
        public readonly string $type,
        public readonly ?string $assetId,
        public readonly ?string $uploadId = null,
        public readonly ?string $playbackId = null,
        public readonly ?string $playbackUrl = null,
        public readonly ?string $thumbnailUrl = null,
        public readonly ?float $durationSeconds = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?string $failureReason = null,
        public readonly ?string $videoId = null, // our id, echoed back via provider metadata/passthrough
    ) {}
}
