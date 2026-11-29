<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VideoStatus;
use App\Http\Controllers\Controller;
use App\Jobs\TranscodeVideo;
use App\Models\Video;
use App\Models\VideoUploadSession;
use App\Services\Video\LocalVideoProvider;
use App\Services\Video\VideoProviderManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * tus 1.0 core protocol for videos stored on our own server: HEAD returns the current offset, PATCH appends.
 * The URL token is a per-upload capability created by POST /videos/upload-sessions for the signed-in creator.
 */
class LocalUploadController extends Controller
{
    public function __construct(private readonly VideoProviderManager $providers) {}

    public function head(string $token): Response
    {
        $session = $this->session($token);

        return response('', 200, $this->headers($session, $this->offset($session)));
    }

    public function patch(Request $request, string $token): Response
    {
        $session = $this->session($token);
        if ($session->completed_at) {
            return response('', 204, $this->headers($session, (int) $session->upload_length));
        }
        if ($request->header('Content-Type') !== 'application/offset+octet-stream') {
            return response('', 415, ['Tus-Resumable' => '1.0.0']);
        }

        // One writer at a time per upload.
        $lock = Cache::lock('tus-upload:'.$session->id, 120);
        if (! $lock->get()) {
            return response('', 423, ['Tus-Resumable' => '1.0.0']);
        }

        try {
            $offset = $this->offset($session);
            if ((int) $request->header('Upload-Offset', -1) !== $offset) {
                return response('', 409, $this->headers($session, $offset));
            }
            $remaining = (int) $session->upload_length - $offset;
            $declared = (int) $request->header('Content-Length', 0);
            if ($declared > $remaining) {
                return response('', 413, $this->headers($session, $offset));
            }

            $path = $this->provider()->incomingPath($session->video_id);
            @mkdir(dirname($path), 0750, true);
            $out = fopen($path, 'ab');
            $in = $request->getContent(true);
            $written = stream_copy_to_stream($in, $out, $remaining + 1);
            fclose($out);
            if ($written > $remaining) { // more bytes than declared: refuse and roll back this chunk
                $this->truncate($path, $offset);

                return response('', 413, $this->headers($session, $offset));
            }

            $offset += $written;
            if ($offset >= (int) $session->upload_length) {
                $this->complete($session);
            }

            return response('', 204, $this->headers($session, $offset));
        } finally {
            $lock->release();
        }
    }

    private function complete(VideoUploadSession $session): void
    {
        $session->update(['completed_at' => now()]);
        $video = Video::find($session->video_id);
        if ($video && $video->status === VideoStatus::AwaitingUpload) {
            $video->update(['status' => VideoStatus::Processing]);
        }
        TranscodeVideo::dispatch($session->video_id)->onQueue('video');
    }

    private function session(string $token): VideoUploadSession
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1, 404);
        $session = VideoUploadSession::where('provider', 'local')->where('provider_upload_id', $token)->first();
        abort_unless($session && $session->upload_length && ($session->completed_at || $session->expires_at->isFuture()), 404);

        return $session;
    }

    private function offset(VideoUploadSession $session): int
    {
        if ($session->completed_at) {
            return (int) $session->upload_length;
        }
        $path = $this->provider()->incomingPath($session->video_id);
        clearstatcache(true, $path);

        return is_file($path) ? (int) filesize($path) : 0;
    }

    private function headers(VideoUploadSession $session, int $offset): array
    {
        return [
            'Tus-Resumable' => '1.0.0',
            'Upload-Offset' => (string) $offset,
            'Upload-Length' => (string) $session->upload_length,
            'Cache-Control' => 'no-store',
        ];
    }

    private function truncate(string $path, int $size): void
    {
        $h = fopen($path, 'r+');
        ftruncate($h, $size);
        fclose($h);
    }

    private function provider(): LocalVideoProvider
    {
        /** @var LocalVideoProvider */
        return $this->providers->driver('local');
    }
}
