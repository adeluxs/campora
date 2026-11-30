<?php

namespace App\Services\Video;

use App\Support\DomainError;

class VideoProviderManager
{
    /** @var array<string, VideoProvider> */
    private array $resolved = [];

    public function default(): VideoProvider
    {
        return $this->driver(config('video.provider'));
    }

    public function driver(string $name): VideoProvider
    {
        if ($name === 'fake' && app()->isProduction()) {
            throw new DomainError('unknown_provider', 'The fake video provider is disabled in production.', 404);
        }

        return $this->resolved[$name] ??= match ($name) {
            'cloudflare' => new CloudflareStreamProvider(config('video.providers.cloudflare')),
            'mux' => new MuxProvider(config('video.providers.mux')),
            'local' => new LocalVideoProvider(config('video.providers.local')),
            'fake' => new FakeVideoProvider(config('video.providers.fake')),
            default => throw new DomainError('unknown_provider', 'Unknown video provider.', 404),
        };
    }

    public function extend(string $name, VideoProvider $provider): void
    {
        $this->resolved[$name] = $provider;
    }
}
