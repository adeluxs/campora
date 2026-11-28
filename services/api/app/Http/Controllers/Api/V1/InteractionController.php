<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VideoResource;
use App\Models\Video;
use App\Services\Feed\ViewerState;
use App\Services\InteractionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InteractionController extends Controller
{
    public function __construct(private readonly InteractionService $interactions) {}

    public function like(Request $request, Video $video): JsonResponse
    {
        $this->interactions->like($request->user(), $video);

        return $this->state($video, ['liked' => true]);
    }

    public function unlike(Request $request, Video $video): JsonResponse
    {
        $this->interactions->unlike($request->user(), $video);

        return $this->state($video, ['liked' => false]);
    }

    public function bookmark(Request $request, Video $video): JsonResponse
    {
        $this->interactions->bookmark($request->user(), $video);

        return $this->state($video, ['bookmarked' => true]);
    }

    public function unbookmark(Request $request, Video $video): JsonResponse
    {
        $this->interactions->unbookmark($request->user(), $video);

        return $this->state($video, ['bookmarked' => false]);
    }

    public function share(Request $request, Video $video): JsonResponse
    {
        abort_unless($video->isVisibleTo($request->user('sanctum')), 404);
        $data = $request->validate(['channel' => ['nullable', Rule::in(['link', 'whatsapp', 'instagram', 'x', 'other'])]]);
        $this->interactions->share($request->user('sanctum'), $video, $data['channel'] ?? 'link');

        return $this->state($video, []);
    }

    public function view(Request $request, Video $video): JsonResponse
    {
        abort_unless($video->isVisibleTo($request->user('sanctum')) && $video->isDistributable(), 404);
        $data = $request->validate([
            'watch_ms' => ['required', 'integer', 'min:0', 'max:3600000'],
            'replays' => ['nullable', 'integer', 'min:0', 'max:100'],
            'device_id' => ['nullable', 'string', 'max:100'],
        ]);
        $key = hash('sha256', ($data['device_id'] ?? '').'|'.$request->ip().'|'.$request->userAgent());
        $this->interactions->recordView($request->user('sanctum'), $key, $video, $data['watch_ms'], $data['replays'] ?? 0);

        return response()->json(['success' => true], 202);
    }

    public function notInterested(Request $request, Video $video): JsonResponse
    {
        $this->interactions->notInterested($request->user(), $video);

        return response()->json(['success' => true]);
    }

    public function bookmarks(Request $request): JsonResponse
    {
        $ids = DB::table('bookmarks')->where('user_id', $request->user()->id)->orderByDesc('created_at')->limit(100)->pluck('video_id');
        $videos = Video::with(['user.profile', 'user.university', 'university', 'category', 'hashtags'])->distributable()
            ->whereIn('id', $ids)->get()->sortBy(fn ($v) => $ids->search($v->id))->values();

        return response()->json(['success' => true, 'data' => VideoResource::collection(ViewerState::attach($videos, $request->user()))]);
    }

    private function state(Video $video, array $viewer): JsonResponse
    {
        $fresh = $video->fresh();

        return response()->json(['success' => true, 'data' => [
            'video_id' => $video->id,
            'viewer' => $viewer,
            'stats' => ['likes' => $fresh->likes_count, 'comments' => $fresh->comments_count,
                'shares' => $fresh->shares_count, 'bookmarks' => $fresh->bookmarks_count],
        ]]);
    }
}
