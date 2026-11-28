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
use App\Models\Hashtag;
use App\Models\University;
use App\Models\User;
use App\Models\VideoCategory;
use App\Services\Feed\FeedService;
use App\Services\Feed\ViewerState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DiscoverController extends Controller
{
    public function __construct(private readonly FeedService $feed) {}

    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user('sanctum');
        if (! $viewer && ($ttl = config('campora.feed.anonymous_cache_seconds')) > 0 && ! $request->attributes->get('no_cache')) {
            $request->attributes->set('no_cache', true);

            return response()->json(Cache::remember('anon:discover', $ttl, fn () => $this->index($request)->getData(true)));
        }

        $hashtags = Cache::remember('discover:hashtags', now()->addMinutes(5), fn () => DB::table('video_hashtags')
            ->join('videos', 'videos.id', '=', 'video_hashtags.video_id')
            ->join('hashtags', 'hashtags.id', '=', 'video_hashtags.hashtag_id')
            ->where('videos.status', 'published')->where('videos.moderation_status', 'approved')
            ->where('videos.published_at', '>=', now()->subDays(7))
            ->groupBy('hashtags.id', 'hashtags.tag')
            ->orderByRaw('COUNT(*) DESC')->limit(15)
            ->get(['hashtags.tag', DB::raw('COUNT(*) as recent_videos')]));

        $newCreators = User::with(['profile', 'university'])->where('status', 'active')
            ->where('videos_count', '>', 0)->where('created_at', '>=', now()->subDays(30))
            ->whereNotIn('id', $viewer ? $viewer->blockedUserIds() : [])
            ->orderByDesc('followers_count')->limit(10)->get();

        $popularCreators = User::with(['profile', 'university'])->where('status', 'active')->where('videos_count', '>', 0)
            ->whereNotIn('id', $viewer ? $viewer->blockedUserIds() : [])
            ->orderByDesc('followers_count')->limit(10)->get();

        return response()->json(['success' => true, 'data' => [
            'trending' => VideoResource::collection($this->feed->trending($viewer, 12)),
            'on_your_campus' => $viewer?->university_id
                ? VideoResource::collection($this->feed->trending($viewer, 8, $viewer->university_id)) : [],
            'trending_hashtags' => $hashtags,
            'new_creators' => UserSummaryResource::collection($newCreators),
            'popular_creators' => UserSummaryResource::collection($popularCreators),
            'challenges' => ChallengeResource::collection(CampusChallenge::where('status', 'active')->where('ends_at', '>', now())
                ->withCount('entries')->orderBy('ends_at')->limit(6)->get()),
            'events' => CampusEventResource::collection(CampusEvent::with('university')->where('status', 'approved')
                ->where('starts_at', '>=', now())->orderBy('starts_at')->limit(6)->get()),
            'categories' => VideoCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'slug', 'name']),
        ]]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['success' => true,
            'data' => Cache::remember('categories', now()->addHour(), fn () => VideoCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'slug', 'name']))]);
    }

    /** Search across creators, videos (caption), hashtags, universities and events with optional filters. */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:80'],
            'type' => ['nullable', Rule::in(['all', 'users', 'videos', 'hashtags', 'universities', 'events'])],
            'university' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:48'],
            'state' => ['nullable', 'string', 'max:40'],
        ]);
        $viewer = $request->user('sanctum');
        $term = trim($data['q']);
        $like = '%'.addcslashes(ltrim($term, '#@'), '%_\\').'%';
        $type = $data['type'] ?? 'all';
        $universityId = isset($data['university']) ? University::where('slug', $data['university'])->value('id') : null;
        $categoryId = isset($data['category']) ? VideoCategory::where('slug', $data['category'])->value('id') : null;
        $out = [];

        if (in_array($type, ['all', 'users'], true)) {
            $out['users'] = UserSummaryResource::collection(User::with(['profile', 'university'])->where('status', '!=', 'suspended')
                ->where(fn ($q) => $q->where('username', 'ilike', $like)->orWhere('name', 'ilike', $like))
                ->when($universityId, fn ($q) => $q->where('university_id', $universityId)->where('student_verified_until', '>', now()))
                ->whereNotIn('id', $viewer ? $viewer->blockedUserIds() : [])
                ->orderByDesc('followers_count')->limit(20)->get());
        }
        if (in_array($type, ['all', 'videos'], true)) {
            $videos = $this->feed->base($viewer)
                ->where(fn ($q) => $q->where('caption', 'ilike', $like)
                    ->orWhereHas('hashtags', fn ($h) => $h->where('tag', 'ilike', $like)))
                ->when($universityId, fn ($q) => $q->where('videos.university_id', $universityId))
                ->when($categoryId, fn ($q) => $q->where('videos.category_id', $categoryId))
                ->when($data['state'] ?? null, fn ($q, $s) => $q->whereHas('university', fn ($u) => $u->where('state', $s)))
                ->orderByDesc('rank_score')->limit(20)->get();
            $out['videos'] = VideoResource::collection(ViewerState::attach($videos, $viewer));
        }
        if (in_array($type, ['all', 'hashtags'], true)) {
            $out['hashtags'] = Hashtag::where('tag', 'ilike', $like)->orderByDesc('videos_count')->limit(15)->get(['tag', 'videos_count']);
        }
        if (in_array($type, ['all', 'universities'], true)) {
            $out['universities'] = UniversityResource::collection(University::where('is_active', true)
                ->where(fn ($q) => $q->where('name', 'ilike', $like)->orWhere('short_name', 'ilike', $like)->orWhere('city', 'ilike', $like))
                ->when($data['state'] ?? null, fn ($q, $s) => $q->where('state', $s))->limit(15)->get());
        }
        if (in_array($type, ['all', 'events'], true)) {
            $out['events'] = CampusEventResource::collection(CampusEvent::with('university')->where('status', 'approved')
                ->where('starts_at', '>=', now()->subDay())->where('title', 'ilike', $like)
                ->when($universityId, fn ($q) => $q->where('university_id', $universityId))->orderBy('starts_at')->limit(15)->get());
        }

        return response()->json(['success' => true, 'data' => $out]);
    }

    public function hashtag(Request $request, string $tag): JsonResponse
    {
        $hashtag = Hashtag::where('tag', mb_strtolower(ltrim($tag, '#')))->firstOrFail();
        $page = $this->feed->hashtag($hashtag->id, $request->user('sanctum'), $request->query('cursor'));

        return response()->json(['success' => true, 'data' => VideoResource::collection($page['items']),
            'meta' => ['hashtag' => $hashtag->tag, 'videos_count' => $hashtag->videos_count, 'next_cursor' => $page['next_cursor']]]);
    }
}
