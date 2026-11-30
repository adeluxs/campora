<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampusEventResource;
use App\Http\Resources\ChallengeResource;
use App\Http\Resources\UniversityResource;
use App\Http\Resources\UserSummaryResource;
use App\Http\Resources\VideoResource;
use App\Models\CampusChallenge;
use App\Models\CampusEvent;
use App\Models\University;
use App\Models\User;
use App\Services\Feed\FeedService;
use App\Support\DomainError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class UniversityController extends Controller
{
    public function __construct(private readonly FeedService $feed) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:80'], 'state' => ['nullable', 'string', 'max:40'], 'type' => ['nullable', 'string']]);
        $key = 'universities:'.Cache::get('universities:version', 1).':'.md5(json_encode($request->only(['q', 'state', 'type'])));
        $list = Cache::remember($key, now()->addMinutes(10), function () use ($request) {
            return University::where('is_active', true)
                ->when($request->q, fn ($q, $term) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$term}%")->orWhere('short_name', 'ilike', "%{$term}%")))
                ->when($request->state, fn ($q, $s) => $q->where('state', $s))
                ->when($request->type, fn ($q, $t) => $q->where('type', $t))
                ->orderBy('name')->get();
        });

        return response()->json(['success' => true, 'data' => UniversityResource::collection($list)]);
    }

    /** Campus page: header, trending videos, popular student creators, upcoming events and active challenges. */
    public function show(Request $request, University $university): JsonResponse
    {
        abort_unless($university->is_active, 404);
        $viewer = $request->user();
        if (! $viewer && ($ttl = config('campora.feed.anonymous_cache_seconds')) > 0 && ! $request->attributes->get('no_cache')) {
            $request->attributes->set('no_cache', true);

            return response()->json(Cache::remember('anon:campus:'.$university->id, $ttl, fn () => $this->show($request, $university)->getData(true)));
        }
        $university->loadCount([
            'students' => fn ($q) => $q->where('student_verified_until', '>', now()),
            'videos' => fn ($q) => $q->where('status', 'published')->where('moderation_status', 'approved'),
        ]);

        $creators = User::with(['profile', 'university'])->where('university_id', $university->id)
            ->where('student_verified_until', '>', now())->where('status', '!=', 'suspended')
            ->orderByDesc('followers_count')->limit(12)->get();

        $events = CampusEvent::with('university')->where('university_id', $university->id)->where('status', 'approved')
            ->where('starts_at', '>=', now()->subHours(6))->orderBy('starts_at')->limit(6)->get();

        $challenges = CampusChallenge::where('status', 'active')->where('ends_at', '>', now())
            ->where(fn ($q) => $q->whereNull('eligible_university_ids')->orWhereJsonContains('eligible_university_ids', $university->id))
            ->orderBy('ends_at')->limit(6)->get();

        return response()->json(['success' => true, 'data' => [
            'university' => new UniversityResource($university),
            'trending' => VideoResource::collection($this->feed->trending($viewer, 12, $university->id)),
            'creators' => UserSummaryResource::collection($creators),
            'events' => CampusEventResource::collection($events),
            'challenges' => ChallengeResource::collection($challenges),
            'viewer' => $viewer ? ['is_member' => $viewer->isVerifiedStudentOf($university->id)] : null,
        ]]);
    }

    public function feed(Request $request, University $university): JsonResponse
    {
        abort_unless($university->is_active, 404);
        $page = $this->feed->university($university->id, $request->user(), $request->query('cursor'));

        return response()->json(['success' => true, 'data' => VideoResource::collection($page['items']), 'meta' => ['next_cursor' => $page['next_cursor']]]);
    }

    /** Verified student directory: only verified members can browse, and only students who opted in appear. */
    public function directory(Request $request, University $university): JsonResponse
    {
        $viewer = $request->user();
        if (! $viewer->isVerifiedStudentOf($university->id) && ! $viewer->hasPermission('users.manage')) {
            throw new DomainError('members_only', 'The student directory is only visible to verified students of this campus.', 403);
        }
        $students = User::with(['profile', 'university'])->where('university_id', $university->id)
            ->where('student_verified_until', '>', now())->where('status', 'active')
            ->whereHas('settings', fn ($q) => $q->where('show_in_campus_directory', true))
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$t}%")->orWhere('username', 'ilike', "%{$t}%")))
            ->whereNotIn('id', $viewer->blockedUserIds())
            ->orderBy('name')->paginate(30);

        return response()->json(['success' => true, 'data' => UserSummaryResource::collection($students->items()),
            'meta' => ['page' => $students->currentPage(), 'has_more' => $students->hasMorePages()]]);
    }
}
