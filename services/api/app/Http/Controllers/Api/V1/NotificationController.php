<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->notifications()->latest()->paginate(30);

        return response()->json(['success' => true,
            'data' => collect($page->items())->map(fn ($n) => [
                'id' => $n->id, 'kind' => $n->data['kind'] ?? $n->type, 'data' => $n->data,
                'read' => $n->read_at !== null, 'created_at' => $n->created_at->toIso8601String(),
            ]),
            'meta' => ['unread' => $request->user()->unreadNotifications()->count(), 'page' => $page->currentPage(), 'has_more' => $page->hasMorePages()]]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate(['ids' => ['nullable', 'array', 'max:100'], 'ids.*' => ['uuid']]);
        $q = $request->user()->unreadNotifications();
        if (! empty($data['ids'])) {
            $q->whereIn('id', $data['ids']);
        }
        $q->update(['read_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:512'], 'platform' => ['required', Rule::in(['android', 'ios', 'web'])]]);
        PushSubscription::updateOrCreate(['token' => $data['token']], ['user_id' => $request->user()->id, 'platform' => $data['platform']]);

        return response()->json(['success' => true]);
    }

    public function unregisterDevice(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:512']]);
        PushSubscription::where('token', $data['token'])->where('user_id', $request->user()->id)->delete();

        return response()->json(['success' => true]);
    }
}
