<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChallengeResource;
use App\Http\Resources\UserSummaryResource;
use App\Http\Resources\VideoResource;
use App\Models\CampusChallenge;
use App\Models\ChallengeEntry;
use App\Models\Video;
use App\Services\Feed\ViewerState;
use App\Support\DomainError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChallengeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = CampusChallenge::withCount('entries')->whereIn('status', ['active', 'judging', 'completed'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'judging' THEN 1 ELSE 2 END")->orderBy('ends_at')->limit(50)->get();

        return response()->json(['success' => true, 'data' => ChallengeResource::collection($items)]);
    }

    public function show(Request $request, CampusChallenge $challenge): JsonResponse
    {
        abort_if($challenge->status->value === 'draft', 404);
        $challenge->loadCount('entries');

        return response()->json(['success' => true, 'data' => [
            'challenge' => new ChallengeResource($challenge),
            'leaderboard' => $this->leaderboard($challenge, $request),
            'universities' => $this->universityStandings($challenge),
        ]]);
    }

    public function enter(Request $request, CampusChallenge $challenge): JsonResponse
    {
        $data = $request->validate(['video_id' => ['required', 'uuid']]);
        $user = $request->user();
        if (! $challenge->isOpenForEntries()) {
            throw new DomainError('challenge_closed', 'This challenge is not accepting entries.', 409);
        }
        if ($challenge->students_only && ! $user->isVerifiedStudent()) {
            throw new DomainError('students_only', 'Only verified students can enter this challenge.', 403);
        }
        if (! $challenge->isEligibleUniversity($user->university_id) && ! empty($challenge->eligible_university_ids)) {
            throw new DomainError('university_ineligible', 'Your university is not part of this challenge.', 403);
        }
        $video = Video::whereKey($data['video_id'])->where('user_id', $user->id)->firstOrFail();
        if (! $video->isDistributable()) {
            throw new DomainError('video_not_published', 'Publish the video before entering it.', 409);
        }
        if (ChallengeEntry::where('campus_challenge_id', $challenge->id)->where('user_id', $user->id)->count() >= 3) {
            throw new DomainError('entry_limit', 'You can enter up to three videos per challenge.', 409);
        }
        $entry = ChallengeEntry::firstOrCreate(
            ['campus_challenge_id' => $challenge->id, 'video_id' => $video->id],
            ['user_id' => $user->id, 'university_id' => $user->isVerifiedStudent() ? $user->university_id : null],
        );

        return response()->json(['success' => true, 'data' => ['entry_id' => $entry->id]], 201);
    }

    /**
     * Transparent scoring: shown publicly with its formula. Engagement is normalised per view, so buying views
     * does not help and farming likes from a few accounts is diluted. Final winners may be set by a jury.
     */
    private function leaderboard(CampusChallenge $challenge, Request $request): array
    {
        $rows = ChallengeEntry::with(['video.user.profile', 'video.user.university', 'video.university', 'video.category', 'video.hashtags'])
            ->where('campus_challenge_id', $challenge->id)->where('status', '!=', 'disqualified')
            ->whereHas('video', fn ($q) => $q->where('status', 'published')->where('moderation_status', 'approved'))
            ->get()
            ->map(function (ChallengeEntry $e) {
                $v = $e->video;
                $computed = round(($v->likes_count + 2 * $v->comments_count + 3 * $v->shares_count + 1.5 * $v->completions_count)
                    / max(1, $v->views_count) * 100 + log(1 + $v->views_count), 3);
                $e->setAttribute('computed_score', $e->score ?? $computed);

                return $e;
            })
            ->sortBy([fn ($a, $b) => ($a->final_rank ?? PHP_INT_MAX) <=> ($b->final_rank ?? PHP_INT_MAX),
                fn ($a, $b) => $b->computed_score <=> $a->computed_score])
            ->take(50)->values();
        ViewerState::attach($rows->pluck('video'), $request->user('sanctum'));

        return [
            'formula' => '(likes + 2×comments + 3×shares + 1.5×completions) ÷ views × 100 + ln(1 + views)',
            'entries' => $rows->map(fn ($e, $i) => [
                'position' => $e->final_rank ?? $i + 1,
                'score' => $e->computed_score,
                'status' => $e->status,
                'creator' => new UserSummaryResource($e->video->user),
                'video' => new VideoResource($e->video),
            ]),
        ];
    }

    private function universityStandings(CampusChallenge $challenge): array
    {
        return DB::table('challenge_entries')->join('universities', 'universities.id', '=', 'challenge_entries.university_id')
            ->join('videos', 'videos.id', '=', 'challenge_entries.video_id')
            ->where('campus_challenge_id', $challenge->id)->where('challenge_entries.status', '!=', 'disqualified')
            ->where('videos.status', 'published')
            ->groupBy('universities.id', 'universities.short_name', 'universities.slug')
            ->orderByRaw('COUNT(*) DESC')
            ->get(['universities.short_name', 'universities.slug', DB::raw('COUNT(*) as entries'), DB::raw('SUM(videos.likes_count) as likes')])
            ->all();
    }
}
