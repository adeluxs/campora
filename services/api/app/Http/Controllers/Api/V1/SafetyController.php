<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReportReason;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\ContentAppeal;
use App\Models\ModerationAction;
use App\Models\Video;
use App\Services\ModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Reporting, moderation transparency and appeals for regular users. */
class SafetyController extends Controller
{
    public function __construct(private readonly ModerationService $moderation) {}

    public function report(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['video', 'comment', 'user'])],
            'id' => ['required', 'uuid'],
            'reason' => ['required', Rule::in(ReportReason::values())],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);
        $report = $this->moderation->report($request->user(), $data['type'], $data['id'], $data['reason'], $data['details'] ?? null);

        return response()->json(['success' => true, 'data' => ['report_id' => $report->id, 'status' => $report->status->value]], 201);
    }

    /** Creators can see why their content was restricted or removed (PRD §Module 9). */
    public function decisions(Request $request): JsonResponse
    {
        $user = $request->user();
        $videoIds = Video::withTrashed()->where('user_id', $user->id)->pluck('id');
        $actions = ModerationAction::where(fn ($w) => $w
            ->where(fn ($q) => $q->where('target_type', 'video')->whereIn('target_id', $videoIds))
            ->orWhere(fn ($q) => $q->where('target_type', 'user')->where('target_id', $user->id))
            ->orWhere(fn ($q) => $q->where('target_type', 'comment')
                ->whereIn('target_id', Comment::withTrashed()->where('user_id', $user->id)->select('id'))))
            ->whereIn('action', ['remove', 'flag', 'hide_comment', 'restrict_user', 'suspend_user'])
            ->latest()->limit(50)->get();
        $appealed = ContentAppeal::where('user_id', $user->id)->whereIn('moderation_action_id', $actions->pluck('id'))
            ->get()->keyBy('moderation_action_id');

        return response()->json(['success' => true, 'data' => $actions->map(fn ($a) => [
            'id' => $a->id,
            'target_type' => $a->target_type,
            'target_id' => $a->target_id,
            'action' => $a->action,
            'reason' => $a->reason,
            'policy' => $a->policy,
            'automated' => $a->moderator_id === null,
            'created_at' => $a->created_at->toIso8601String(),
            'appeal' => ($ap = $appealed->get($a->id)) ? ['status' => $ap->status, 'review_note' => $ap->review_note] : null,
        ])]);
    }

    public function appeal(Request $request, ModerationAction $action): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:10', 'max:1000']]);
        $appeal = $this->moderation->appeal($request->user(), $action, $data['message']);

        return response()->json(['success' => true, 'data' => ['appeal_id' => $appeal->id, 'status' => $appeal->status]], 201);
    }
}
