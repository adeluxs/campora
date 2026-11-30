<?php

namespace App\Services\Video;

final class UploadTicket
{
    public function __construct(
        public readonly string $uploadId,
        public readonly string $uploadUrl,
        public readonly string $method,          // POST (Cloudflare form upload / tus) or PUT (Mux)
        public readonly \DateTimeInterface $expiresAt,
        public readonly ?string $assetId = null, // known immediately for some providers (Cloudflare uid)
        public readonly string $protocol = 'http', // http | tus
    ) {}
}
