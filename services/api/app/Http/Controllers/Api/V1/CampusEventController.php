<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampusEventResource;
use App\Models\CampusEvent;
use App\Models\University;
use App\Support\DomainError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Campus Radar. */
class CampusEventController extends Controller
{
    public const CATEGORIES = ['concert', 'sports', 'talent_show', 'celebration', 'organization', 'announcement', 'competition', 'other'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['university' => ['nullable', 'string'], 'category' => ['nullable', Rule::in(self::CATEGORIES)]]);
        $events = CampusEvent::with(['university', 'organizer.profile'])->where('status', 'approved')
            ->where(fn ($q) => $q->where('ends_at', '>=', now())->orWhere(fn ($w) => $w->whereNull('ends_at')->where('starts_at', '>=', now()->subHours(6))))
            ->when($request->query('university'), fn ($q, $slug) => $q->whereHas('university', fn ($u) => $u->where('slug', $slug)))
            ->when($request->query('category'), fn ($q, $c) => $q->where('category', $c))
            ->orderBy('starts_at')->paginate(20);

        return response()->json(['success' => true, 'data' => CampusEventResource::collection($events->items()),
            'meta' => ['page' => $events->currentPage(), 'has_more' => $events->hasMorePages()]]);
    }

    public function show(Request $request, CampusEvent $event): JsonResponse
    {
        $viewer = $request->user('sanctum');
        $visible = $event->status->value === 'approved' || ($viewer && ($viewer->id === $event->organizer_id || $viewer->hasPermission('events.manage')));
        abort_unless($visible, 404);

        return response()->json(['success' => true, 'data' => new CampusEventResource($event->load(['university', 'organizer.profile']))]);
    }

    /** Organisers submit events; they appear only after approval. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'university_id' => ['nullable', 'uuid', Rule::exists('universities', 'id')],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:3000'],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'venue' => ['nullable', 'string', 'max:190'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'cover_url' => ['nullable', 'url:https', 'max:500'],
            'ticket_url' => ['nullable', 'url:https', 'max:500'],
        ]);
        $user = $request->user();
        if (! $user->email_verified_at) {
            throw new DomainError('email_unverified', 'Verify your email before submitting events.', 403);
        }
        $pending = CampusEvent::where('organizer_id', $user->id)->where('status', 'pending')->count();
        if ($pending >= 5) {
            throw new DomainError('too_many_pending', 'You already have several events awaiting review.', 429);
        }
        if (isset($data['university_id']) && ! University::whereKey($data['university_id'])->where('is_active', true)->exists()) {
            throw new DomainError('university_inactive', 'This university is not yet supported.');
        }
        $event = CampusEvent::create($data + ['organizer_id' => $user->id, 'status' => 'pending']);

        return response()->json(['success' => true, 'data' => new CampusEventResource($event->load('university'))], 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $events = CampusEvent::with('university')->where('organizer_id', $request->user()->id)->latest()->limit(50)->get();

        return response()->json(['success' => true, 'data' => CampusEventResource::collection($events)]);
    }
}
