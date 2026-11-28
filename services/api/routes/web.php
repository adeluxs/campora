<?php

use App\Models\Video;
use App\Services\Video\SignatureVerifier;
use App\Services\Video\VideoService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['service' => 'campora-api', 'docs' => url('/api/v1/health')]));

/*
 * Local-only stand-in for a video provider's direct-upload endpoint. Accepts the file, discards it and emits the
 * same signed "ready" webhook a real provider would, pointing at a public test stream. Never registered in production.
 */
if (! app()->isProduction() && config('video.provider') === 'fake') {
    Route::match(['put', 'post'], '/fake-video-upload/{uploadId}', function (Request $request, string $uploadId, VideoService $videos) {
        $video = Video::where('provider', 'fake')->where('provider_upload_id', $uploadId)->firstOrFail();
        $body = json_encode([
            'id' => 'evt_'.$uploadId, 'type' => 'ready', 'asset_id' => $video->provider_asset_id, 'video_id' => $video->id,
            'duration' => 30,
        ]);
        $sig = SignatureVerifier::sign($body, config('video.providers.fake.webhook_secret'), time(), 't', 'v1');
        $webhook = Request::create('/api/v1/webhooks/video/fake', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_CAMPORA_SIGNATURE' => $sig,
        ], $body);
        $videos->handleWebhook('fake', $webhook);
        $video->refresh()->forceFill([
            'playback_url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
            'thumbnail_url' => $video->thumbnail_url ?? 'https://picsum.photos/seed/'.$video->id.'/540/960',
        ])->save();

        return response()->noContent();
    })->withoutMiddleware([VerifyCsrfToken::class, ValidateCsrfToken::class]);
}
