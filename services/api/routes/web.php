<?php

use App\Models\Video;
use App\Services\Video\SignatureVerifier;
use App\Services\Video\VideoService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['service' => 'campora-api', 'docs' => url('/api/v1/health')]));

/*
 * Local-only stand-ins for a video provider's upload endpoints. They accept the bytes, discard them and emit the
 * same signed "ready" webhook a real provider would, pointing playback at a public HLS test stream.
 * Never registered in production.
 */
if (! app()->isProduction() && config('video.provider') === 'fake') {
    $noCsrf = [ValidateCsrfToken::class];

    $finish = function (Video $video, string $eventKey): void {
        $body = json_encode([
            'id' => 'evt_'.$eventKey, 'type' => 'ready', 'asset_id' => $video->provider_asset_id, 'video_id' => $video->id,
            'duration' => 30,
        ]);
        $sig = SignatureVerifier::sign($body, config('video.providers.fake.webhook_secret'), time(), 't', 'v1');
        $webhook = Request::create('/api/v1/webhooks/video/fake', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_CAMPORA_SIGNATURE' => $sig,
        ], $body);
        app(VideoService::class)->handleWebhook('fake', $webhook);
        $video->refresh()->forceFill([
            'playback_url' => 'https://test-streams.mux.dev/x36xhzz/x36xhzz.m3u8',
            'thumbnail_url' => $video->thumbnail_url ?? 'https://picsum.photos/seed/'.$video->id.'/540/960',
        ])->save();
    };

    // Single-request upload (PUT or form POST).
    Route::match(['put', 'post'], '/fake-video-upload/{uploadId}', function (string $uploadId) use ($finish) {
        $video = Video::where('provider', 'fake')->where('provider_upload_id', $uploadId)->firstOrFail();
        $finish($video, $uploadId);

        return response()->noContent();
    })->withoutMiddleware($noCsrf);

    // tus 1.0 core protocol: HEAD reports the offset, PATCH appends from that offset.
    $tusHeaders = fn (array $state) => [
        'Tus-Resumable' => '1.0.0',
        'Upload-Offset' => (string) $state['offset'],
        'Upload-Length' => (string) $state['length'],
        'Cache-Control' => 'no-store',
    ];

    Route::match(['head', 'get'], '/fake-tus/{id}', function (string $id) use ($tusHeaders) {
        $state = cache()->get("fake-tus:{$id}");
        abort_unless($state, 404);

        return response('', 200, $tusHeaders($state));
    });

    Route::patch('/fake-tus/{id}', function (Request $request, string $id) use ($tusHeaders, $finish) {
        $state = cache()->get("fake-tus:{$id}");
        abort_unless($state, 404);
        if ($request->header('Content-Type') !== 'application/offset+octet-stream') {
            return response('', 415, ['Tus-Resumable' => '1.0.0']);
        }
        if ((int) $request->header('Upload-Offset', -1) !== $state['offset']) {
            return response('', 409, $tusHeaders($state)); // client must HEAD and resume from the real offset
        }
        $state['offset'] = min($state['length'], $state['offset'] + strlen($request->getContent()));
        cache()->put("fake-tus:{$id}", $state, now()->addDay());

        if ($state['offset'] >= $state['length']) {
            $video = Video::where('provider', 'fake')->where('provider_upload_id', $id)->firstOrFail();
            $finish($video, $id);
        }

        return response('', 204, $tusHeaders($state));
    })->withoutMiddleware($noCsrf);
}
