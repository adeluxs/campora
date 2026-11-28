<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VideoResource;
use App\Services\Feed\FeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class FeedController extends Controller
{
    public function __construct(private readonly FeedService $feed) {}

    public function forYou(Request $request): JsonResponse
    {
        $request->validate(['cursor' => ['nullable', 'string', 'max:500'], 'limit' => ['nullable', 'integer', 'between:1,30']]);
        $viewer = $request->user('sanctum');
        if (! $viewer && ($ttl = config('campora.feed.anonymous_cache_seconds')) > 0) {
            $key = 'anon:foryou:'.md5($request->query('cursor').'|'.$request->integer('limit'));

            return response()->json(Cache::remember($key, $ttl, fn () => $this->page(
                $this->feed->forYou(null, $request->query('cursor'), $request->integer('limit') ?: null)
            )->getData(true)));
        }

        return $this->page($this->feed->forYou($viewer, $request->query('cursor'), $request->integer('limit') ?: null));
    }

    public function following(Request $request): JsonResponse
    {
        $request->validate(['cursor' => ['nullable', 'string', 'max:500'], 'limit' => ['nullable', 'integer', 'between:1,30']]);

        return $this->page($this->feed->following($request->user(), $request->query('cursor'), $request->integer('limit') ?: null));
    }

    private function page(array $page): JsonResponse
    {
        return response()->json(['success' => true, 'data' => VideoResource::collection($page['items']),
            'meta' => ['next_cursor' => $page['next_cursor']]]);
    }
}
