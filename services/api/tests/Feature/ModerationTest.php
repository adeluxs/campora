<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Comment;
use App\Models\ContentReport;
use App\Models\ModerationAction;
use App\Models\User;
use App\Models\Video;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    public function test_reports_are_deduplicated_and_high_risk_reasons_pull_video_from_feed(): void
    {
        $video = Video::factory()->published()->create();
        $this->actingAsUser();
        $a = $this->postJson('/api/v1/reports', ['type' => 'video', 'id' => $video->id, 'reason' => 'spam'])->assertCreated()->json('data.report_id');
        $b = $this->postJson('/api/v1/reports', ['type' => 'video', 'id' => $video->id, 'reason' => 'spam'])->json('data.report_id');
        $this->assertSame($a, $b);
        $this->assertSame('approved', $video->fresh()->moderation_status->value);

        $this->actingAsUser();
        $this->postJson('/api/v1/reports', ['type' => 'video', 'id' => $video->id, 'reason' => 'non_consensual_recording'])->assertCreated();
        $this->assertSame('flagged', $video->fresh()->moderation_status->value);
        $this->assertSame(2, ContentReport::where('priority', 'high')->count());
        $this->getJson('/api/v1/feed/for-you')->assertJsonCount(0, 'data');
    }

    public function test_admin_routes_enforce_role_permissions(): void
    {
        $target = User::factory()->create();
        $this->actingAsUser();
        $this->getJson('/api/v1/admin/overview')->assertForbidden();

        $this->actingAsUser(User::factory()->withRole('moderator')->create());
        $this->getJson('/api/v1/admin/overview')->assertOk();
        $this->getJson('/api/v1/admin/reports')->assertOk();
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->postJson("/api/v1/admin/users/{$target->id}/suspend", ['reason' => 'x'])->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();

        $this->actingAsUser(User::factory()->withRole('admin')->create());
        $this->getJson('/api/v1/admin/users')->assertOk();
        $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => [['name' => 'moderator']]])->assertForbidden();

        $this->actingAsUser(User::factory()->withRole('super_admin')->create());
        $this->putJson("/api/v1/admin/users/{$target->id}/roles", ['roles' => [['name' => 'moderator']]])->assertOk();
        $this->assertTrue($target->fresh()->hasPermission('videos.moderate'));
    }

    public function test_resolving_report_removes_video_notifies_creator_and_allows_appeal(): void
    {
        $video = Video::factory()->published()->create();
        $creator = $video->user;
        $this->actingAsUser();
        $rid = $this->postJson('/api/v1/reports', ['type' => 'video', 'id' => $video->id, 'reason' => 'harassment', 'details' => 'Mocks a classmate'])->json('data.report_id');

        $mod = $this->actingAsUser(User::factory()->withRole('moderator')->create());
        $this->getJson('/api/v1/admin/reports')->assertJsonPath('data.0.target.id', $video->id);
        $this->postJson("/api/v1/admin/reports/{$rid}/resolve", ['outcome' => 'remove_content', 'note' => 'Targeted humiliation'])->assertOk()
            ->assertJsonPath('data.status', 'actioned');
        $this->postJson("/api/v1/admin/reports/{$rid}/resolve", ['outcome' => 'dismiss'])->assertStatus(409);
        $this->assertSame('removed', $video->fresh()->status->value);
        $this->assertTrue(AuditLog::where('action', 'report.remove_content')->where('actor_id', $mod->id)->exists());

        $this->actingAsUser($creator);
        $this->getJson("/api/v1/videos/{$video->id}")->assertNotFound();
        $decisions = $this->getJson('/api/v1/me/moderation-decisions')->assertOk()->json('data');
        $removal = collect($decisions)->firstWhere('action', 'remove');
        $this->assertSame('Targeted humiliation', $removal['reason']);
        $this->postJson("/api/v1/appeals/{$removal['id']}", ['message' => 'This was a skit filmed with consent.'])->assertCreated();
        $this->postJson("/api/v1/appeals/{$removal['id']}", ['message' => 'Again please, I insist.'])->assertStatus(409);

        // Someone else cannot appeal another person's decision.
        $this->actingAsUser();
        $this->postJson("/api/v1/appeals/{$removal['id']}", ['message' => 'Not mine but appealing'])->assertNotFound();

        // The same moderator cannot decide the appeal; a different one can overturn it.
        $this->actingAsUser($mod);
        $appealId = $this->getJson('/api/v1/admin/appeals')->json('data.0.id');
        $this->postJson("/api/v1/admin/appeals/{$appealId}/decision", ['decision' => 'overturned'])->assertStatus(403);
        $this->actingAsUser(User::factory()->withRole('moderator')->create());
        $this->postJson("/api/v1/admin/appeals/{$appealId}/decision", ['decision' => 'overturned', 'note' => 'Consent shown'])->assertOk();
        $this->assertSame('published', $video->fresh()->status->value);
    }

    public function test_comment_reports_hide_comment(): void
    {
        $video = Video::factory()->published()->create();
        $author = $this->actingAsUser();
        $cid = $this->postJson("/api/v1/videos/{$video->id}/comments", ['body' => 'nasty words'])->json('data.id');
        $this->actingAsUser();
        $rid = $this->postJson('/api/v1/reports', ['type' => 'comment', 'id' => $cid, 'reason' => 'bullying'])->json('data.report_id');
        $this->actingAsUser(User::factory()->withRole('moderator')->create());
        $this->postJson("/api/v1/admin/reports/{$rid}/resolve", ['outcome' => 'remove_content'])->assertOk();
        $this->assertSame('hidden', Comment::find($cid)->status);
        $this->getJson("/api/v1/videos/{$video->id}/comments")->assertJsonPath('data.0.body', null);
        $this->assertSame(1, $author->notifications()->where('type', 'comment_hidden')->count());
    }

    public function test_suspension_revokes_tokens_and_hides_content_restore_reverts(): void
    {
        $video = Video::factory()->published()->create();
        $user = $video->user;
        $user->createToken('phone');
        $admin = $this->actingAsUser(User::factory()->withRole('admin')->create());
        $this->postJson("/api/v1/admin/users/{$user->id}/suspend", ['reason' => 'Repeated harassment'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->getJson('/api/v1/feed/for-you')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/users/{$user->username}")->assertNotFound();

        $this->postJson("/api/v1/admin/users/{$admin->id}/suspend", ['reason' => 'self'])->assertStatus(403);
        $this->postJson("/api/v1/admin/users/{$user->id}/restore", ['reason' => 'Appeal accepted'])->assertOk();
        $this->assertSame('active', $user->fresh()->status->value);
        $this->assertSame(3, ModerationAction::whereIn('action', ['suspend_user', 'restore_user'])->count() + 1);
    }

    public function test_admins_cannot_restrict_staff_without_super_admin(): void
    {
        $mod = User::factory()->withRole('moderator')->create();
        $this->actingAsUser(User::factory()->withRole('admin')->create());
        $this->postJson("/api/v1/admin/users/{$mod->id}/restrict", ['reason' => 'x', 'days' => 3])->assertStatus(403);
    }

    public function test_overview_metrics_and_audit_log(): void
    {
        Video::factory()->published()->count(3)->create();
        $this->actingAsUser(User::factory()->withRole('admin')->create());
        $this->getJson('/api/v1/admin/overview')->assertOk()->assertJsonPath('data.content.published_videos', 3);
        $u = User::factory()->create();
        $this->getJson("/api/v1/admin/users/{$u->id}")->assertOk();
        $this->getJson('/api/v1/admin/audit-logs?action=admin.user_viewed')->assertOk()->assertJsonPath('data.0.subject_id', $u->id);
    }
}
