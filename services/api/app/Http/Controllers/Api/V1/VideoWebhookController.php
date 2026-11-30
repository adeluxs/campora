<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Video\VideoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VideoWebhookController extends Controller
{
    public function __construct(private readonly VideoService $videos) {}

    public function __invoke(Request $request, string $provider): JsonResponse
    {
        $result = $this->videos->handleWebhook($provider, $request);

        return response()->json(['success' => true] + $result);
    }
}
