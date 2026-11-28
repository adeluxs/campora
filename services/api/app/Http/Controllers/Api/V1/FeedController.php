<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VideoResource;
use App\Services\Feed\FeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeedController extends Controller
{
    public function __construct(private readonly FeedService $feed) {}

    public function forYou(Request $request): JsonResponse
    {
        $request->validate(['cursor' => ['nullable', 'string', 'max:500'], 'limit' => ['nullable', 'integer', 'between:1,30']]);
        $page = $this->feed->forYou($request->user('sanctum'), $request->query('cursor'), $request->integer('limit') ?: null);

        return $this->page($page);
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
