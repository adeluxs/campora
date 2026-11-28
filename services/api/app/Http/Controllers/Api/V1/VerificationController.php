<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\VerificationResource;
use App\Models\StudentVerification;
use App\Models\University;
use App\Services\Verification\StudentVerificationService;
use App\Support\DomainError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VerificationController extends Controller
{
    public function __construct(private readonly StudentVerificationService $service) {}

    public function index(Request $request): JsonResponse
    {
        $items = $request->user()->verifications()->with('university')->withCount('documents')->latest()->get();

        return response()->json(['success' => true, 'data' => VerificationResource::collection($items)]);
    }

    public function store(Request $request): JsonResponse
    {
        $maxKb = config('campora.verification.max_document_kb');
        $data = $request->validate([
            'university_id' => ['required', 'uuid', Rule::exists('universities', 'id')],
            'method' => ['required', Rule::in([VerificationMethod::InstitutionalEmail->value, VerificationMethod::IdCard->value])],
            'institutional_email' => ['required_if:method,institutional_email', 'nullable', 'email:rfc', 'max:190'],
            'document' => ['required_if:method,id_card', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', "max:{$maxKb}"],
            'document_kind' => ['nullable', Rule::in(['student_id_card', 'admission_letter', 'other'])],
            'student_status' => ['nullable', Rule::in(['undergraduate', 'postgraduate', 'diploma', 'other'])],
            'matric_number' => ['nullable', 'string', 'max:40'],
            'expected_graduation_year' => ['nullable', 'integer', 'between:'.now()->year.','.(now()->year + 8)],
        ]);
        if (! $request->user()->email_verified_at) {
            throw new DomainError('email_unverified', 'Verify your account email before applying for student verification.', 403);
        }

        $verification = $this->service->start($request->user(), University::findOrFail($data['university_id']), $data, $request->file('document'));

        return response()->json(['success' => true, 'data' => new VerificationResource($verification->load('university'))], 201);
    }

    public function confirmEmail(Request $request, StudentVerification $verification): JsonResponse
    {
        $this->own($request, $verification);
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $verification = $this->service->confirmEmail($request->user(), $verification, $data['code']);

        return response()->json(['success' => true, 'data' => new VerificationResource($verification->load('university'))]);
    }

    public function resubmit(Request $request, StudentVerification $verification): JsonResponse
    {
        $this->own($request, $verification);
        $maxKb = config('campora.verification.max_document_kb');
        $data = $request->validate([
            'document' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', "max:{$maxKb}"],
            'document_kind' => ['nullable', Rule::in(['student_id_card', 'admission_letter', 'other'])],
        ]);
        $verification = $this->service->resubmit($request->user(), $verification, $request->file('document'), $data['document_kind'] ?? null);

        return response()->json(['success' => true, 'data' => new VerificationResource($verification->load('university'))]);
    }

    public function cancel(Request $request, StudentVerification $verification): JsonResponse
    {
        $this->own($request, $verification);
        if (! $verification->isOpen() && $verification->status !== VerificationStatus::NeedsResubmission) {
            throw new DomainError('invalid_state', 'This verification can no longer be cancelled.', 409);
        }
        $verification->update(['status' => VerificationStatus::Cancelled]);
        $verification->documents()->update(['purge_after' => now()]);

        return response()->json(['success' => true]);
    }

    private function own(Request $request, StudentVerification $verification): void
    {
        abort_unless($verification->user_id === $request->user()->id, 404);
    }
}
