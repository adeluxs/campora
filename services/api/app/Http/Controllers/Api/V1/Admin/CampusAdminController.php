<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampusEventResource;
use App\Http\Resources\ChallengeResource;
use App\Http\Resources\UniversityResource;
use App\Models\AuditLog;
use App\Models\CampusChallenge;
use App\Models\CampusEvent;
use App\Models\ChallengeEntry;
use App\Models\University;
use App\Notifications\ActivityNotification;
use App\Support\Audit;
use App\Support\DomainError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Universities, Campus Radar event approval, challenges and the audit log. */
class CampusAdminController extends Controller
{
    /** Includes inactive campuses and the student email domains used for verification. */
    public function universities(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => University::withCount([
            'students' => fn ($q) => $q->where('student_verified_until', '>', now()),
        ])->orderBy('name')->get()->map(fn (University $u) => (new UniversityResource($u))->resolve() + [
            'email_domains' => $u->email_domains ?? [],
            'is_active' => $u->is_active,
        ])]);
    }

    public function storeUniversity(Request $request): JsonResponse
    {
        $data = $this->validateUniversity($request);
        $university = University::create($data + ['slug' => $data['slug'] ?? Str::slug($data['short_name'])]);
        Audit::record('university.created', $university);
        Cache::forever('universities:version', (int) Cache::get('universities:version', 1) + 1);

        return response()->json(['success' => true, 'data' => new UniversityResource($university)], 201);
    }

    public function updateUniversity(Request $request, University $university): JsonResponse
    {
        $university->update($this->validateUniversity($request, $university));
        Audit::record('university.updated', $university, $university->getChanges());
        Cache::forever('universities:version', (int) Cache::get('universities:version', 1) + 1);

        return response()->json(['success' => true, 'data' => new UniversityResource($university)]);
    }

    public function events(Request $request): JsonResponse
    {
        $events = CampusEvent::with(['university', 'organizer.profile'])->where('status', $request->query('status', 'pending'))
            ->orderBy('starts_at')->paginate(30);

        return response()->json(['success' => true, 'data' => CampusEventResource::collection($events->items()),
            'meta' => ['page' => $events->currentPage(), 'total' => $events->total()]]);
    }

    public function decideEvent(Request $request, CampusEvent $event): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])], 'note' => ['nullable', 'string', 'max:500']]);
        $user = $request->user();
        // Campus ambassadors may only decide events for the university they are scoped to.
        $scopes = $user->roles->where('name', 'campus_ambassador')->pluck('pivot.university_id')->filter();
        if (! $user->hasRole('admin') && ! $user->hasRole('super_admin') && $scopes->isNotEmpty() && ! $scopes->contains($event->university_id)) {
            throw new DomainError('out_of_scope', 'You can only review events for your campus.', 403);
        }
        $event->update(['status' => $data['decision'], 'reviewed_by' => $user->id, 'review_note' => $data['note'] ?? null]);
        Audit::record('event.'.$data['decision'], $event);
        $event->organizer->notify(new ActivityNotification('event_'.$data['decision'], ['event_id' => $event->id, 'title' => $event->title, 'note' => $data['note'] ?? null]));

        return response()->json(['success' => true, 'data' => new CampusEventResource($event)]);
    }

    public function challenges(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => ChallengeResource::collection(CampusChallenge::withCount('entries')->latest()->limit(100)->get())]);
    }

    public function storeChallenge(Request $request): JsonResponse
    {
        $data = $this->validateChallenge($request);
        $challenge = CampusChallenge::create(array_merge($data, [
            'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(5)),
            'created_by' => $request->user()->id,
            'hashtag' => mb_strtolower(ltrim($data['hashtag'], '#')),
        ]));
        Audit::record('challenge.created', $challenge);

        return response()->json(['success' => true, 'data' => new ChallengeResource($challenge)], 201);
    }

    public function updateChallenge(Request $request, CampusChallenge $challenge): JsonResponse
    {
        $data = $this->validateChallenge($request, true);
        if (isset($data['hashtag'])) {
            $data['hashtag'] = mb_strtolower(ltrim($data['hashtag'], '#'));
        }
        $challenge->update($data);
        Audit::record('challenge.updated', $challenge, $challenge->getChanges());

        return response()->json(['success' => true, 'data' => new ChallengeResource($challenge)]);
    }

    /** Record final standings (jury decision or confirmed weighted score) and disqualifications. Audited. */
    public function finalizeChallenge(Request $request, CampusChallenge $challenge): JsonResponse
    {
        $data = $request->validate([
            'results' => ['required', 'array', 'max:50'],
            'results.*.entry_id' => ['required', 'uuid'],
            'results.*.rank' => ['nullable', 'integer', 'min:1'],
            'results.*.score' => ['nullable', 'numeric'],
            'results.*.disqualified' => ['nullable', 'boolean'],
        ]);
        foreach ($data['results'] as $r) {
            $entry = ChallengeEntry::where('campus_challenge_id', $challenge->id)->whereKey($r['entry_id'])->firstOrFail();
            $entry->update([
                'final_rank' => $r['rank'] ?? null,
                'score' => $r['score'] ?? $entry->score,
                'status' => ($r['disqualified'] ?? false) ? 'disqualified' : (($r['rank'] ?? null) === 1 ? 'winner' : 'active'),
            ]);
        }
        $challenge->update(['status' => 'completed']);
        Audit::record('challenge.finalized', $challenge, ['results' => $data['results']]);

        return response()->json(['success' => true]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $request->validate(['action' => ['nullable', 'string', 'max:64'], 'actor_id' => ['nullable', 'uuid']]);
        $logs = AuditLog::with('actor:id,username')
            ->when($request->query('action'), fn ($q, $a) => $q->where('action', 'like', $a.'%'))
            ->when($request->query('actor_id'), fn ($q, $id) => $q->where('actor_id', $id))
            ->latest('created_at')->latest('id')->paginate(50);

        return response()->json(['success' => true, 'data' => collect($logs->items())->map(fn ($l) => [
            'id' => $l->id, 'action' => $l->action, 'actor' => $l->actor?->username, 'subject_type' => $l->subject_type,
            'subject_id' => $l->subject_id, 'metadata' => $l->metadata, 'ip_address' => $l->ip_address,
            'created_at' => $l->created_at->toIso8601String(),
        ]), 'meta' => ['page' => $logs->currentPage(), 'total' => $logs->total()]]);
    }

    private function validateUniversity(Request $request, ?University $existing = null): array
    {
        $req = $existing ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$req, 'string', 'max:190'],
            'short_name' => [$req, 'string', 'max:32'],
            'slug' => ['sometimes', 'alpha_dash', 'max:64', Rule::unique('universities')->ignore($existing?->id)],
            'type' => [$req, Rule::in(['university', 'polytechnic', 'college_of_education', 'other'])],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'state' => ['nullable', 'string', 'max:64'],
            'city' => ['nullable', 'string', 'max:64'],
            'email_domains' => ['nullable', 'array', 'max:10'],
            'email_domains.*' => ['string', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/i'],
            'logo_url' => ['nullable', 'url'],
            'cover_url' => ['nullable', 'url'],
            'hashtag' => ['nullable', 'string', 'max:64'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function validateChallenge(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$req, 'string', 'max:150'],
            'description' => [$req, 'string', 'max:3000'],
            'rules' => ['nullable', 'string', 'max:5000'],
            'type' => [$req, Rule::in(['comedy', 'dance', 'fashion', 'talent', 'educational', 'sports', 'photography', 'inter_university'])],
            'hashtag' => [$req, 'string', 'max:100', 'regex:/^#?[\p{L}\p{N}_]+$/u'],
            'eligible_university_ids' => ['nullable', 'array'],
            'eligible_university_ids.*' => ['uuid', Rule::exists('universities', 'id')],
            'students_only' => ['sometimes', 'boolean'],
            'sponsor_name' => ['nullable', 'string', 'max:150'],
            'prize_description' => ['nullable', 'string', 'max:300'],
            'winner_selection' => ['sometimes', Rule::in(['jury', 'weighted_score'])],
            'starts_at' => [$req, 'date'],
            'ends_at' => [$req, 'date', 'after:starts_at'],
            'status' => ['sometimes', Rule::in(['draft', 'active', 'judging', 'completed', 'cancelled'])],
        ]);
    }
}
