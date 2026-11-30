<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VideoStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VideoResource;
use App\Models\Video;
use App\Services\Feed\ViewerState;
use App\Services\Video\VideoProviderManager;
use App\Services\Video\VideoService;
use App\Support\DomainError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VideoController extends Controller
{
    public function __construct(private readonly VideoService $videos, private readonly VideoProviderManager $providers) {}

    /** Step 1–3: returns a direct-upload URL. The file goes straight to the video provider. */
    public function createUpload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file_name' => ['required', 'string', 'max:200'],
            'mime_type' => ['required', Rule::in(config('campora.video.allowed_mime_types'))],
            'size_bytes' => ['required', 'integer', 'min:1'],
            'duration_seconds' => ['nullable', 'numeric', 'min:0'],
            // Clients that speak tus should send true: uploads then survive dropped connections.
            'resumable' => ['nullable', 'boolean'],
        ]);
        $result = $this->videos->createUploadSession($request->user(), $data);
        $ticket = $result['ticket'];

        return response()->json(['success' => true, 'data' => [
            'video_id' => $result['video']->id,
            'upload' => [
                'url' => $ticket->uploadUrl,
                'method' => $ticket->method,
                'protocol' => $ticket->protocol,
                'expires_at' => $ticket->expiresAt->format(DATE_ATOM),
                'provider' => $result['video']->provider,
            ],
            'limits' => [
                'max_duration_seconds' => config('campora.video.max_duration_seconds'),
                'min_duration_seconds' => config('campora.video.min_duration_seconds'),
                'max_upload_mb' => config('campora.video.max_upload_mb'),
            ],
        ]], 201);
    }

    public function uploaded(Request $request, Video $video): JsonResponse
    {
        $this->own($request, $video);

        return response()->json(['success' => true, 'data' => $this->present($this->videos->markUploaded($video))]);
    }

    public function update(Request $request, Video $video): JsonResponse
    {
        $this->own($request, $video);
        abort_if($video->status === VideoStatus::Removed, 404);
        $data = $request->validate([
            'caption' => ['sometimes', 'nullable', 'string', 'max:2200'],
            'category_id' => ['sometimes', 'nullable', 'integer', Rule::exists('video_categories', 'id')->where('is_active', true)],
            'university_id' => ['sometimes', 'nullable', 'uuid'],
            'hashtags' => ['sometimes', 'array', 'max:30'],
            'hashtags.*' => ['string', 'max:100'],
            'visibility' => ['sometimes', Rule::in(['public', 'followers', 'private'])],
            'comment_permission' => ['sometimes', Rule::in(['everyone', 'followers', 'nobody'])],
            'sound_title' => ['sometimes', 'nullable', 'string', 'max:190'],
            'sound_attribution' => ['sometimes', 'nullable', 'string', 'max:190'],
            'location_label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'scheduled_for' => ['sometimes', 'nullable', 'date', 'after:now', 'before:+30 days'],
        ]);
        $video = $this->videos->updateMetadata($video, $request->user(), $data);

        return response()->json(['success' => true, 'data' => $this->present($video)]);
    }

    public function publish(Request $request, Video $video): JsonResponse
    {
        $this->own($request, $video);
        $video = $this->videos->requestPublish($video);

        return response()->json(['success' => true, 'data' => $this->present($video)]);
    }

    public function show(Request $request, Video $video): JsonResponse
    {
        $video->load(['user.profile', 'user.university', 'university', 'category', 'hashtags']);
        if (! $video->isVisibleTo($request->user())) {
            abort(404);
        }

        return response()->json(['success' => true, 'data' => $this->present($video)]);
    }

    public function mine(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(VideoStatus::values())]]);
        $videos = Video::with(['user.profile', 'university', 'category', 'hashtags'])->where('user_id', $request->user()->id)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(20);

        return response()->json(['success' => true,
            'data' => VideoResource::collection(ViewerState::attach($videos->getCollection(), $request->user())),
            'meta' => ['page' => $videos->currentPage(), 'has_more' => $videos->hasMorePages()]]);
    }

    public function destroy(Request $request, Video $video): JsonResponse
    {
        $this->own($request, $video);
        if ($video->provider_asset_id) {
            rescue(fn () => $this->providers->driver($video->provider)->deleteAsset($video->provider_asset_id), report: true);
        }
        if ($video->status === VideoStatus::Published) {
            $video->user()->where('videos_count', '>', 0)->decrement('videos_count');
        }
        $video->delete();

        return response()->json(['success' => true]);
    }

    private function own(Request $request, Video $video): void
    {
        if ($video->user_id !== $request->user()->id) {
            throw new DomainError('not_found', 'The requested resource was not found.', 404);
        }
    }

    private function present(Video $video): VideoResource
    {
        $video->loadMissing(['user.profile', 'user.university', 'university', 'category', 'hashtags']);
        ViewerState::attach(collect([$video]), request()->user());

        return new VideoResource($video);
    }
}
