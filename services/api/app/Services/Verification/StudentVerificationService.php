<?php

namespace App\Services\Verification;

use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Models\StudentVerification;
use App\Models\University;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\VerificationHistory;
use App\Notifications\ActivityNotification;
use App\Services\OtpService;
use App\Support\Audit;
use App\Support\DomainError;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StudentVerificationService
{
    public function __construct(private readonly OtpService $otp) {}

    /** Begin a verification. Institutional email starts an OTP flow; ID card goes straight to human review. */
    public function start(User $user, University $university, array $data, ?UploadedFile $document = null): StudentVerification
    {
        if (! $university->is_active) {
            throw new DomainError('university_inactive', 'This university is not yet supported.');
        }
        if ($user->verifications()->whereIn('status', ['awaiting_email_code', 'pending_review'])->exists()) {
            throw new DomainError('verification_in_progress', 'You already have a verification in progress.', 409);
        }

        $method = VerificationMethod::from($data['method']);

        return DB::transaction(function () use ($user, $university, $data, $document, $method) {
            $verification = StudentVerification::create([
                'user_id' => $user->id,
                'university_id' => $university->id,
                'method' => $method,
                'status' => VerificationStatus::PendingReview,
                'student_status' => $data['student_status'] ?? 'undergraduate',
                'expected_graduation_year' => $data['expected_graduation_year'] ?? null,
                'matric_number_hash' => isset($data['matric_number'])
                    ? hash_hmac('sha256', strtoupper(trim($data['matric_number'])), config('app.key')) : null,
            ]);

            if ($method === VerificationMethod::InstitutionalEmail) {
                $email = strtolower(trim($data['institutional_email']));
                if (! $university->ownsEmail($email)) {
                    throw new DomainError('email_domain_mismatch', 'That email address does not belong to '.$university->name.'.');
                }
                $verification->update(['institutional_email' => $email, 'status' => VerificationStatus::AwaitingEmailCode]);
                $this->log($verification, null, VerificationStatus::AwaitingEmailCode, $user->id, 'Institutional email code sent');
                DB::afterCommit(fn () => $this->otp->issue($user, 'institutional_email', $email));
            } else {
                if (! $document) {
                    throw new DomainError('document_required', 'Upload a photo of your student ID card.');
                }
                $this->storeDocument($verification, $document, $data['document_kind'] ?? 'student_id_card');
                $verification->update(['submitted_at' => now()]);
                $this->log($verification, null, VerificationStatus::PendingReview, $user->id, 'Evidence submitted for review');
            }

            return $verification->fresh();
        });
    }

    public function confirmEmail(User $user, StudentVerification $verification, string $code): StudentVerification
    {
        if ($verification->status !== VerificationStatus::AwaitingEmailCode) {
            throw new DomainError('invalid_state', 'This verification is not waiting for an email code.', 409);
        }
        $this->otp->verify($user, 'institutional_email', $code);

        return $this->approve($verification, null, 'Institutional email confirmed');
    }

    public function resubmit(User $user, StudentVerification $verification, UploadedFile $document, ?string $kind): StudentVerification
    {
        if ($verification->status !== VerificationStatus::NeedsResubmission) {
            throw new DomainError('invalid_state', 'This verification is not awaiting new evidence.', 409);
        }

        return DB::transaction(function () use ($user, $verification, $document, $kind) {
            $this->storeDocument($verification, $document, $kind ?? 'student_id_card');
            $from = $verification->status;
            $verification->update(['status' => VerificationStatus::PendingReview, 'submitted_at' => now()]);
            $this->log($verification, $from, VerificationStatus::PendingReview, $user->id, 'Evidence resubmitted');

            return $verification;
        });
    }

    /** Reviewer decision: approved | rejected | needs_resubmission. */
    public function decide(StudentVerification $verification, User $reviewer, string $decision, ?string $reason): StudentVerification
    {
        if ($verification->status !== VerificationStatus::PendingReview) {
            throw new DomainError('invalid_state', 'Only verifications pending review can be decided.', 409);
        }
        if ($verification->user_id === $reviewer->id) {
            throw new DomainError('conflict_of_interest', 'You cannot review your own verification.', 403);
        }

        return match ($decision) {
            'approved' => $this->approve($verification, $reviewer, $reason),
            'rejected', 'needs_resubmission' => $this->close($verification, $reviewer, VerificationStatus::from($decision), $reason),
            default => throw new DomainError('invalid_decision', 'Unknown decision.'),
        };
    }

    public function documentUrl(VerificationDocument $document): string
    {
        return \URL::temporarySignedRoute(
            'api.v1.admin.verification-documents.show',
            now()->addMinutes(config('campora.verification.evidence_url_ttl_minutes')),
            ['document' => $document->id],
            absolute: false, // relative signature: valid whether opened on the API host or through the web proxy
        );
    }

    /** Expire approved verifications past their revalidation date. Returns number expired. */
    public function expireDue(): int
    {
        $count = 0;
        StudentVerification::where('status', VerificationStatus::Approved)->where('expires_at', '<', now())
            ->chunkById(200, function ($batch) use (&$count) {
                foreach ($batch as $verification) {
                    DB::transaction(function () use ($verification) {
                        $verification->update(['status' => VerificationStatus::Expired]);
                        $this->log($verification, VerificationStatus::Approved, VerificationStatus::Expired, null, 'Revalidation required');
                        $verification->user?->notify(new ActivityNotification('verification_expired', [
                            'verification_id' => $verification->id,
                        ]));
                    });
                    $count++;
                }
            });

        return $count;
    }

    /** Delete evidence files past their retention period. Returns number purged. */
    public function purgeEvidence(): int
    {
        $count = 0;
        VerificationDocument::whereNotNull('purge_after')->where('purge_after', '<', now())
            ->chunkById(200, function ($docs) use (&$count) {
                foreach ($docs as $doc) {
                    Storage::disk($doc->disk)->delete($doc->path);
                    $doc->delete();
                    $count++;
                }
            });

        return $count;
    }

    private function approve(StudentVerification $verification, ?User $reviewer, ?string $reason): StudentVerification
    {
        return DB::transaction(function () use ($verification, $reviewer, $reason) {
            $from = $verification->status;
            $expires = now()->addDays(config('campora.verification.validity_days'));
            $verification->update([
                'status' => VerificationStatus::Approved,
                'decided_at' => now(),
                'decided_by' => $reviewer?->id,
                'decision_reason' => $reason,
                'verified_at' => now(),
                'expires_at' => $expires,
            ]);
            $verification->user->forceFill([
                'university_id' => $verification->university_id,
                'student_verified_until' => $expires,
            ])->save();

            $this->schedulePurge($verification);
            $this->log($verification, $from, VerificationStatus::Approved, $reviewer?->id, $reason);
            if ($reviewer) {
                Audit::record('verification.approved', $verification, ['user_id' => $verification->user_id], $reviewer->id);
            }
            $verification->user->notify(new ActivityNotification('verification_approved', [
                'verification_id' => $verification->id,
                'university' => $verification->university->name,
            ]));

            return $verification;
        });
    }

    private function close(StudentVerification $verification, User $reviewer, VerificationStatus $to, ?string $reason): StudentVerification
    {
        if (! $reason) {
            throw new DomainError('reason_required', 'Give the student a reason so they know what to fix.');
        }

        return DB::transaction(function () use ($verification, $reviewer, $to, $reason) {
            $from = $verification->status;
            $verification->update([
                'status' => $to,
                'decided_at' => now(),
                'decided_by' => $reviewer->id,
                'decision_reason' => $reason,
            ]);
            if ($to === VerificationStatus::Rejected) {
                $this->schedulePurge($verification);
            }
            $this->log($verification, $from, $to, $reviewer->id, $reason);
            Audit::record('verification.'.$to->value, $verification, ['user_id' => $verification->user_id], $reviewer->id);
            $verification->user->notify(new ActivityNotification('verification_'.$to->value, [
                'verification_id' => $verification->id,
                'reason' => $reason,
            ]));

            return $verification;
        });
    }

    private function storeDocument(StudentVerification $verification, UploadedFile $file, string $kind): VerificationDocument
    {
        $disk = config('campora.verification.evidence_disk');
        $path = Storage::disk($disk)->putFile('verifications/'.$verification->id, $file);

        return $verification->documents()->create([
            'kind' => $kind,
            'disk' => $disk,
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ]);
    }

    private function schedulePurge(StudentVerification $verification): void
    {
        $verification->documents()->update([
            'purge_after' => now()->addDays(config('campora.verification.evidence_retention_days')),
        ]);
    }

    private function log(StudentVerification $v, ?VerificationStatus $from, VerificationStatus $to, ?string $actorId, ?string $note): void
    {
        VerificationHistory::create([
            'student_verification_id' => $v->id,
            'actor_id' => $actorId,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'note' => $note,
            'created_at' => now(),
        ]);
    }
}
