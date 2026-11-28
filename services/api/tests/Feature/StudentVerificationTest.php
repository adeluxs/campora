<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\StudentVerification;
use App\Models\University;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Notifications\OneTimeCodeNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentVerificationTest extends TestCase
{
    private University $uni;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->uni = University::factory()->create(['email_domains' => ['student.unilag.edu.ng'], 'slug' => 'unilag']);
    }

    public function test_institutional_email_flow_grants_student_status(): void
    {
        Notification::fake();
        $user = $this->actingAsUser();

        $this->postJson('/api/v1/verifications', [
            'university_id' => $this->uni->id, 'method' => 'institutional_email', 'institutional_email' => 'me@gmail.com',
        ])->assertStatus(422)->assertJsonPath('error.code', 'email_domain_mismatch');

        $id = $this->postJson('/api/v1/verifications', [
            'university_id' => $this->uni->id, 'method' => 'institutional_email', 'institutional_email' => 'ade@student.unilag.edu.ng',
        ])->assertCreated()->assertJsonPath('data.status', 'awaiting_email_code')->json('data.id');

        $code = null;
        Notification::assertSentTo(new AnonymousNotifiable, OneTimeCodeNotification::class, function ($n, $ch, $to) use (&$code) {
            $code = $n->code;

            return $to->routes['mail'] === 'ade@student.unilag.edu.ng';
        });

        $this->postJson("/api/v1/verifications/{$id}/confirm-email", ['code' => $code])->assertOk()->assertJsonPath('data.status', 'approved');
        $user->refresh();
        $this->assertTrue($user->isVerifiedStudentOf($this->uni->id));
        $this->assertTrue($user->canPublishVideos());
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.is_verified_student', true)->assertJsonPath('data.university.slug', 'unilag');
    }

    public function test_unverified_email_cannot_apply_and_only_one_open_application(): void
    {
        $this->actingAsUser(User::factory()->unverified()->create());
        $this->postJson('/api/v1/verifications', ['university_id' => $this->uni->id, 'method' => 'id_card',
            'document' => UploadedFile::fake()->image('id.jpg')])->assertStatus(403);

        $this->actingAsUser();
        $this->postJson('/api/v1/verifications', ['university_id' => $this->uni->id, 'method' => 'id_card',
            'document' => UploadedFile::fake()->image('id.jpg')])->assertCreated()->assertJsonPath('data.status', 'pending_review');
        $this->postJson('/api/v1/verifications', ['university_id' => $this->uni->id, 'method' => 'id_card',
            'document' => UploadedFile::fake()->image('id.jpg')])->assertStatus(409);
    }

    public function test_id_card_review_by_reviewer_with_private_evidence(): void
    {
        $student = $this->actingAsUser();
        $vid = $this->postJson('/api/v1/verifications', [
            'university_id' => $this->uni->id, 'method' => 'id_card', 'matric_number' => '190401001',
            'document' => UploadedFile::fake()->image('id.jpg', 800, 500),
        ])->assertCreated()->json('data.id');

        // Student-facing payload never links evidence or reveals the matric number.
        $mine = $this->getJson('/api/v1/verifications')->assertOk()->getContent();
        $this->assertStringNotContainsString('verifications/', $mine);
        $this->assertStringNotContainsString('190401001', $mine);
        $doc = VerificationDocument::first();
        Storage::disk('private')->assertExists($doc->path);

        // Students and moderators without the permission are refused.
        $this->getJson("/api/v1/admin/verifications/{$vid}")->assertForbidden();
        $this->actingAsUser(User::factory()->withRole('moderator')->create());
        $this->getJson("/api/v1/admin/verifications/{$vid}")->assertForbidden();

        $reviewer = $this->actingAsUser(User::factory()->withRole('verification_reviewer')->create());
        $this->getJson('/api/v1/admin/verifications')->assertOk()->assertJsonCount(1, 'data');
        $case = $this->getJson("/api/v1/admin/verifications/{$vid}")->assertOk()->json('data');
        $this->assertTrue($case['has_matric_number']);
        $url = $case['documents'][0]['url'];

        // Signed URL works for the reviewer; tampering or a missing permission fails.
        $this->assertStringStartsWith('/api/v1/', $url);
        $this->get($url)->assertOk();
        $this->get($url.'x')->assertForbidden();
        Sanctum::actingAs($student);
        $this->get($url)->assertForbidden();
        Sanctum::actingAs($reviewer);

        $this->postJson("/api/v1/admin/verifications/{$vid}/decision", ['decision' => 'rejected'])->assertStatus(422)
            ->assertJsonPath('error.code', 'reason_required');
        $this->postJson("/api/v1/admin/verifications/{$vid}/decision", ['decision' => 'needs_resubmission', 'reason' => 'Photo is blurry'])
            ->assertOk()->assertJsonPath('data.status', 'needs_resubmission');

        Sanctum::actingAs($student);
        $this->postJson("/api/v1/verifications/{$vid}/resubmit", ['document' => UploadedFile::fake()->image('id2.jpg')])->assertOk();

        Sanctum::actingAs($reviewer);
        $this->postJson("/api/v1/admin/verifications/{$vid}/decision", ['decision' => 'approved'])->assertOk();
        $this->assertTrue($student->fresh()->isVerifiedStudent());
        $this->assertNotNull(VerificationDocument::first()->purge_after);
        $this->assertTrue(AuditLog::where('action', 'verification.document_accessed')->exists());
        $this->assertSame(['pending_review', 'needs_resubmission', 'pending_review', 'approved'],
            StudentVerification::find($vid)->history->pluck('to_status')->all());
    }

    public function test_reviewer_cannot_decide_own_verification(): void
    {
        $this->actingAsUser(User::factory()->withRole('verification_reviewer')->create());
        $vid = $this->postJson('/api/v1/verifications', ['university_id' => $this->uni->id, 'method' => 'id_card',
            'document' => UploadedFile::fake()->image('id.jpg')])->json('data.id');
        $this->postJson("/api/v1/admin/verifications/{$vid}/decision", ['decision' => 'approved'])->assertStatus(403)
            ->assertJsonPath('error.code', 'conflict_of_interest');
    }

    public function test_expiry_revokes_student_privileges_and_evidence_is_purged(): void
    {
        $user = User::factory()->student($this->uni)->create();
        $v = StudentVerification::create(['user_id' => $user->id, 'university_id' => $this->uni->id, 'method' => 'id_card',
            'status' => 'approved', 'expires_at' => now()->subDay()]);
        $user->forceFill(['student_verified_until' => now()->subDay()])->save();
        Storage::disk('private')->put('verifications/x.jpg', 'img');
        $v->documents()->create(['disk' => 'private', 'path' => 'verifications/x.jpg', 'mime_type' => 'image/jpeg',
            'size_bytes' => 3, 'sha256' => str_repeat('a', 64), 'purge_after' => now()->subMinute()]);

        $this->artisan('verifications:expire')->assertSuccessful();
        $this->artisan('verifications:purge-evidence')->assertSuccessful();

        $this->assertSame('expired', $v->fresh()->status->value);
        $this->assertFalse($user->fresh()->isVerifiedStudent());
        Storage::disk('private')->assertMissing('verifications/x.jpg');
        $this->assertSame(0, VerificationDocument::count());
    }
}
