<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CommentResource;
use App\Http\Resources\UserSummaryResource;
use App\Http\Resources\VideoResource;
use App\Models\Comment;
use App\Models\ContentAppeal;
use App\Models\ContentReport;
use App\Models\User;
use App\Models\Video;
use App\Services\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ModerationAdminController extends Controller
{
    public function __construct(private readonly ModerationService $moderation) {}

    /** Reports grouped by target, highest priority and most reported first. */
    public function reports(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(ReportStatus::values())], 'type' => ['nullable', Rule::in(['video', 'comment', 'user'])]]);
        $reports = ContentReport::with(['reportable', 'reporter:id,username'])
            ->where('status', $request->query('status', 'open'))
            ->when($request->query('type'), fn ($q, $t) => $q->where('reportable_type', $t))
            ->orderByRaw("CASE priority WHEN 'high' THEN 0 ELSE 1 END")->oldest()->paginate(30);

        $counts = DB::table('content_reports')->where('status', 'open')
            ->whereIn('reportable_id', collect($reports->items())->pluck('reportable_id'))
            ->groupBy('reportable_id')->selectRaw('reportable_id, COUNT(*) as n')->pluck('n', 'reportable_id');

        return response()->json(['success' => true, 'data' => collect($reports->items())->map(fn (ContentReport $r) => [
            'id' => $r->id,
            'reason' => $r->reason->value,
            'details' => $r->details,
            'priority' => $r->priority,
            'status' => $r->status->value,
            'reporter' => $r->reporter?->username,
            'target_type' => $r->reportable_type,
            'target' => $this->presentTarget($r->reportable),
            'open_reports_on_target' => (int) ($counts[$r->reportable_id] ?? 0),
            'created_at' => $r->created_at->toIso8601String(),
        ]), 'meta' => ['page' => $reports->currentPage(), 'total' => $reports->total()]]);
    }

    public function resolveReport(Request $request, ContentReport $report): JsonResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['dismiss', 'remove_content', 'restrict_user', 'suspend_user'])],
            'note' => ['nullable', 'string', 'max:500'],
            'restrict_days' => ['nullable', 'integer', 'between:1,365'],
        ]);
        $report = $this->moderation->resolve($report, $request->user(), $data['outcome'], $data['note'] ?? null, $data['restrict_days'] ?? null);

        return response()->json(['success' => true, 'data' => ['status' => $report->status->value]]);
    }

    public function videoQueue(Request $request): JsonResponse
    {
        $videos = Video::with(['user.profile', 'user.university', 'university', 'category', 'hashtags'])
            ->where('moderation_status', $request->query('moderation_status', 'flagged'))
            ->oldest('updated_at')->paginate(30);

        return response()->json(['success' => true, 'data' => VideoResource::collection($videos->items()),
            'meta' => ['page' => $videos->currentPage(), 'total' => $videos->total()]]);
    }

    public function approveVideo(Request $request, Video $video): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->moderation->approveVideo($video, $request->user(), $data['reason'] ?? null);

        return response()->json(['success' => true]);
    }

    public function removeVideo(Request $request, Video $video): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'policy' => ['nullable', 'string', 'max:48']]);
        $this->moderation->removeVideo($video, $request->user(), $data['reason'], $data['policy'] ?? null);

        return response()->json(['success' => true]);
    }

    public function appeals(Request $request): JsonResponse
    {
        $appeals = ContentAppeal::with(['action', 'user:id,username'])->where('status', $request->query('status', 'open'))->oldest()->paginate(30);

        return response()->json(['success' => true, 'data' => collect($appeals->items())->map(fn ($a) => [
            'id' => $a->id, 'status' => $a->status, 'message' => $a->message, 'user' => $a->user?->username,
            'action' => $a->action->only(['id', 'action', 'reason', 'policy', 'target_type', 'target_id']),
            'created_at' => $a->created_at->toIso8601String(),
        ]), 'meta' => ['page' => $appeals->currentPage(), 'total' => $appeals->total()]]);
    }

    public function decideAppeal(Request $request, ContentAppeal $appeal): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['upheld', 'overturned'])], 'note' => ['nullable', 'string', 'max:500']]);
        $this->moderation->decideAppeal($appeal, $request->user(), $data['decision'], $data['note'] ?? null);

        return response()->json(['success' => true]);
    }

    private function presentTarget($target): ?array
    {
        return match (true) {
            $target instanceof Video => (new VideoResource($target->loadMissing(['user.profile', 'university', 'category', 'hashtags'])))->resolve(),
            $target instanceof Comment => (new CommentResource($target->loadMissing('user.profile')))->resolve(),
            $target instanceof User => (new UserSummaryResource($target->loadMissing('profile')))->resolve() + ['status' => $target->status->value],
            default => null,
        };
    }
}
