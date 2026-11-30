<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\Video;
use App\Services\InteractionService;
use App\Support\Cursor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function __construct(private readonly InteractionService $interactions) {}

    public function index(Request $request, Video $video): JsonResponse
    {
        $viewer = $request->user('sanctum');
        abort_unless($video->isVisibleTo($viewer), 404);
        $request->validate(['parent_id' => ['nullable', 'uuid'], 'cursor' => ['nullable', 'string']]);

        $q = Comment::with(['user.profile', 'user.university'])->where('video_id', $video->id)->where('status', '!=', 'removed')
            ->where('parent_id', $request->query('parent_id'));
        if ($viewer) {
            $q->whereNotIn('user_id', $viewer->blockedUserIds());
        }
        // Top-level comments newest first; replies oldest first so threads read naturally.
        $desc = ! $request->query('parent_id');
        if ($c = Cursor::decode($request->query('cursor'))) {
            $op = $desc ? '<' : '>';
            $q->whereRaw("(created_at, id) {$op} (CAST(? AS timestamp), CAST(? AS uuid))", [$c['t'], $c['id']]);
        }
        $items = $q->orderBy('created_at', $desc ? 'desc' : 'asc')->orderBy('id', $desc ? 'desc' : 'asc')->limit(21)->get();
        $more = $items->count() > 20;
        $items = $items->take(20);
        $last = $items->last();

        return response()->json(['success' => true, 'data' => CommentResource::collection($items),
            'meta' => ['next_cursor' => $more && $last ? Cursor::encode(['t' => $last->created_at->format('Y-m-d H:i:s.u'), 'id' => $last->id]) : null]]);
    }

    public function store(Request $request, Video $video): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1000'],
            'parent_id' => ['nullable', 'uuid'],
        ]);
        $comment = $this->interactions->comment($request->user(), $video, $data['body'], $data['parent_id'] ?? null);

        return response()->json(['success' => true, 'data' => new CommentResource($comment->load(['user.profile', 'user.university']))], 201);
    }

    /** Authors can delete their own comments; creators can delete comments on their videos. */
    public function destroy(Request $request, Comment $comment): JsonResponse
    {
        $user = $request->user();
        $allowed = $comment->user_id === $user->id || $comment->video?->user_id === $user->id || $user->hasPermission('videos.moderate');
        abort_unless($allowed, 403);
        $this->interactions->deleteComment($comment);

        return response()->json(['success' => true]);
    }
}
