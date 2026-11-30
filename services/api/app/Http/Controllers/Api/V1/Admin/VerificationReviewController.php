<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Models\StudentVerification;
use App\Models\VerificationDocument;
use App\Services\Verification\StudentVerificationService;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerificationReviewController extends Controller
{
    public function __construct(private readonly StudentVerificationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', Rule::in(VerificationStatus::values())], 'university_id' => ['nullable', 'uuid']]);
        $items = StudentVerification::with(['user:id,username,name', 'university:id,short_name,slug'])->withCount('documents')
            ->where('status', $request->query('status', VerificationStatus::PendingReview->value))
            ->when($request->query('university_id'), fn ($q, $u) => $q->where('university_id', $u))
            ->orderBy('submitted_at')->paginate(30);

        return response()->json(['success' => true, 'data' => collect($items->items())->map(fn ($v) => [
            'id' => $v->id, 'status' => $v->status->value, 'method' => $v->method->value,
            'user' => $v->user?->only(['id', 'username', 'name']), 'university' => $v->university?->only(['id', 'short_name', 'slug']),
            'documents' => $v->documents_count, 'submitted_at' => $v->submitted_at?->toIso8601String(),
        ]), 'meta' => ['page' => $items->currentPage(), 'total' => $items->total()]]);
    }

    /** Full case view. Document links are short-lived signed URLs and each access is audited. */
    public function show(StudentVerification $verification): JsonResponse
    {
        $verification->load(['user.profile', 'university', 'documents', 'history.actor:id,username']);
        Audit::record('verification.viewed', $verification);

        return response()->json(['success' => true, 'data' => [
            'id' => $verification->id,
            'status' => $verification->status->value,
            'method' => $verification->method->value,
            'student_status' => $verification->student_status,
            'institutional_email' => $verification->institutional_email,
            'expected_graduation_year' => $verification->expected_graduation_year,
            'has_matric_number' => $verification->matric_number_hash !== null,
            'user' => ['id' => $verification->user->id, 'username' => $verification->user->username, 'name' => $verification->user->name,
                'joined_at' => $verification->user->created_at->toIso8601String()],
            'university' => $verification->university->only(['id', 'name', 'short_name', 'slug']),
            'documents' => $verification->documents->map(fn ($d) => [
                'id' => $d->id, 'kind' => $d->kind, 'mime_type' => $d->mime_type, 'size_bytes' => $d->size_bytes,
                'url' => $this->service->documentUrl($d), 'url_expires_in_seconds' => config('campora.verification.evidence_url_ttl_minutes') * 60,
            ]),
            'history' => $verification->history->map(fn ($h) => [
                'from' => $h->from_status, 'to' => $h->to_status, 'note' => $h->note, 'actor' => $h->actor?->username,
                'at' => $h->created_at->toIso8601String(),
            ]),
            'decision_reason' => $verification->decision_reason,
        ]]);
    }

    /** Signed, expiring, audited stream of a private evidence file. Requires both the signature and the permission. */
    public function document(Request $request, VerificationDocument $document): StreamedResponse
    {
        Audit::record('verification.document_accessed', $document->verification, ['document_id' => $document->id]);
        abort_unless(Storage::disk($document->disk)->exists($document->path), 404);

        return Storage::disk($document->disk)->response($document->path, null, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            // Images display inline; anything else (PDF) downloads, so it never runs in our origin.
            'Content-Disposition' => str_starts_with($document->mime_type, 'image/') ? 'inline' : 'attachment',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; sandbox",
        ]);
    }

    public function decide(Request $request, StudentVerification $verification): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected', 'needs_resubmission'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $verification = $this->service->decide($verification, $request->user(), $data['decision'], $data['reason'] ?? null);

        return response()->json(['success' => true, 'data' => ['status' => $verification->status->value]]);
    }
}
