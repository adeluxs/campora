<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ModerationStatus;
use App\Enums\ReportStatus;
use App\Enums\VideoStatus;
use App\Models\Comment;
use App\Models\ContentAppeal;
use App\Models\ContentReport;
use App\Models\ModerationAction;
use App\Models\User;
use App\Models\Video;
use App\Notifications\ActivityNotification;
use App\Services\Video\VideoService;
use App\Support\Audit;
use App\Support\DomainError;
use Illuminate\Support\Facades\DB;

class ModerationService
{
    private const HIGH_PRIORITY_REASONS = ['non_consensual_recording', 'private_information', 'self_harm', 'violence', 'sexual_content'];

    public function __construct(private readonly VideoService $videos) {}

    public function report(User $reporter, string $type, string $id, string $reason, ?string $details): ContentReport
    {
        $target = match ($type) {
            'video' => Video::findOrFail($id),
            'comment' => Comment::findOrFail($id),
            'user' => User::findOrFail($id),
            default => throw new DomainError('invalid_type', 'Unknown report type.'),
        };
        if ($target instanceof User && $target->id === $reporter->id) {
            throw new DomainError('cannot_report_self', 'You cannot report yourself.');
        }

        $existing = ContentReport::where('reporter_id', $reporter->id)->where('reportable_type', $target->getMorphClass())
            ->where('reportable_id', $target->getKey())->where('status', ReportStatus::Open)->first();
        if ($existing) {
            return $existing;
        }

        $openCount = ContentReport::where('reportable_type', $target->getMorphClass())->where('reportable_id', $target->getKey())
            ->where('status', ReportStatus::Open)->count() + 1;
        $priority = in_array($reason, self::HIGH_PRIORITY_REASONS, true)
            || $openCount >= config('campora.moderation.high_priority_report_threshold') ? 'high' : 'normal';

        return DB::transaction(function () use ($reporter, $target, $reason, $details, $priority) {
            $report = ContentReport::create([
                'reporter_id' => $reporter->id,
                'reportable_type' => $target->getMorphClass(),
                'reportable_id' => $target->getKey(),
                'reason' => $reason,
                'details' => $details,
                'priority' => $priority,
            ]);
            if ($priority === 'high') {
                ContentReport::where('reportable_type', $target->getMorphClass())->where('reportable_id', $target->getKey())
                    ->where('status', ReportStatus::Open)->update(['priority' => 'high']);
                // Pull high-risk published videos from distribution until a human reviews them.
                if ($target instanceof Video && $target->moderation_status === ModerationStatus::Approved) {
                    $target->update(['moderation_status' => ModerationStatus::Flagged]);
                }
            }

            return $report;
        });
    }

    /** Resolve a report: dismiss, or action it (remove content / hide comment / restrict / suspend). */
    public function resolve(ContentReport $report, User $moderator, string $outcome, ?string $note, ?int $restrictDays = null): ContentReport
    {
        if ($report->status !== ReportStatus::Open) {
            throw new DomainError('already_resolved', 'This report has already been resolved.', 409);
        }
        $target = $report->reportable;

        return DB::transaction(function () use ($report, $moderator, $outcome, $note, $restrictDays, $target) {
            $status = ReportStatus::Actioned;
            match ($outcome) {
                'dismiss' => $status = ReportStatus::Dismissed,
                'remove_content' => $this->removeTarget($target, $moderator, $note ?? $report->reason->value, $report),
                'restrict_user' => $this->restrict($this->ownerOf($target), $moderator, $note ?? 'Policy violation', $restrictDays ?? 7, $report->id),
                'suspend_user' => $this->suspend($this->ownerOf($target), $moderator, $note ?? 'Serious policy violation', $report->id),
                default => throw new DomainError('invalid_outcome', 'Unknown outcome.'),
            };

            // Resolve every open report on the same target together.
            ContentReport::where('reportable_type', $report->reportable_type)->where('reportable_id', $report->reportable_id)
                ->where('status', ReportStatus::Open)
                ->update(['status' => $status, 'resolved_by' => $moderator->id, 'resolved_at' => now(), 'resolution_note' => $note]);

            if ($status === ReportStatus::Dismissed && $target instanceof Video && $target->moderation_status === ModerationStatus::Flagged
                && $target->status !== VideoStatus::Removed) {
                $this->approveVideo($target, $moderator, 'Report dismissed');
            }
            Audit::record('report.'.$outcome, $report, ['note' => $note], $moderator->id);

            return $report->fresh();
        });
    }

    public function approveVideo(Video $video, User $moderator, ?string $reason): void
    {
        DB::transaction(function () use ($video, $moderator, $reason) {
            $video->update(['moderation_status' => ModerationStatus::Approved]);
            $this->recordAction($moderator, $video, 'approve', $reason);
            Audit::record('video.approved', $video, [], $moderator->id);
            $this->videos->tryPublish($video->fresh());
        });
    }

    public function removeVideo(Video $video, User $moderator, string $reason, ?string $policy): ModerationAction
    {
        $action = $this->videos->remove($video, $moderator, $reason, $policy);
        Audit::record('video.removed', $video, ['reason' => $reason, 'policy' => $policy], $moderator->id);

        return $action;
    }

    public function restrict(User $user, User $moderator, string $reason, int $days, ?string $reportId = null): ModerationAction
    {
        $this->guardStaffTarget($user, $moderator);
        $user->forceFill(['status' => AccountStatus::Restricted, 'restricted_until' => now()->addDays($days)])->save();
        $action = $this->recordAction($moderator, $user, 'restrict_user', $reason, $reportId);
        Audit::record('user.restricted', $user, ['days' => $days, 'reason' => $reason], $moderator->id);
        $user->notify(new ActivityNotification('account_restricted', [
            'until' => $user->restricted_until->toIso8601String(), 'reason' => $reason, 'moderation_action_id' => $action->id,
        ]));

        return $action;
    }

    public function suspend(User $user, User $moderator, string $reason, ?string $reportId = null): ModerationAction
    {
        $this->guardStaffTarget($user, $moderator);
        $user->forceFill(['status' => AccountStatus::Suspended, 'restricted_until' => null])->save();
        $user->tokens()->delete();
        $action = $this->recordAction($moderator, $user, 'suspend_user', $reason, $reportId);
        Audit::record('user.suspended', $user, ['reason' => $reason], $moderator->id);
        $user->notify(new ActivityNotification('account_suspended', ['reason' => $reason, 'moderation_action_id' => $action->id]));

        return $action;
    }

    public function restoreUser(User $user, User $moderator, ?string $reason): ModerationAction
    {
        $user->forceFill(['status' => AccountStatus::Active, 'restricted_until' => null])->save();
        $action = $this->recordAction($moderator, $user, 'restore_user', $reason);
        Audit::record('user.restored', $user, ['reason' => $reason], $moderator->id);

        return $action;
    }

    public function appeal(User $user, ModerationAction $action, string $message): ContentAppeal
    {
        if (! $this->isAffected($user, $action)) {
            throw new DomainError('not_found', 'The requested resource was not found.', 404);
        }
        if (! in_array($action->action, ['remove', 'hide_comment', 'restrict_user', 'suspend_user', 'flag'], true)) {
            throw new DomainError('not_appealable', 'This decision cannot be appealed.');
        }
        if (ContentAppeal::where('user_id', $user->id)->where('moderation_action_id', $action->id)->exists()) {
            throw new DomainError('already_appealed', 'You have already appealed this decision.', 409);
        }

        return ContentAppeal::create(['user_id' => $user->id, 'moderation_action_id' => $action->id, 'message' => $message]);
    }

    public function decideAppeal(ContentAppeal $appeal, User $moderator, string $decision, ?string $note): ContentAppeal
    {
        if ($appeal->status !== 'open') {
            throw new DomainError('already_resolved', 'This appeal has already been decided.', 409);
        }
        if ($appeal->action->moderator_id === $moderator->id) {
            throw new DomainError('conflict_of_interest', 'A different moderator must review this appeal.', 403);
        }

        return DB::transaction(function () use ($appeal, $moderator, $decision, $note) {
            $appeal->update(['status' => $decision, 'reviewed_by' => $moderator->id, 'review_note' => $note]);
            if ($decision === 'overturned') {
                $target = $appeal->action->target()->withoutGlobalScopes()->first();
                if ($target instanceof Video) {
                    $target->update(['status' => VideoStatus::Ready, 'moderation_status' => ModerationStatus::Approved]);
                    $this->recordAction($moderator, $target, 'restore', 'Appeal overturned');
                    $this->videos->tryPublish($target->fresh());
                } elseif ($target instanceof Comment) {
                    $target->update(['status' => 'visible']);
                    $this->recordAction($moderator, $target, 'restore', 'Appeal overturned');
                } elseif ($target instanceof User) {
                    $this->restoreUser($target, $moderator, 'Appeal overturned');
                }
            }
            Audit::record('appeal.'.$decision, $appeal, ['note' => $note], $moderator->id);
            $appeal->user->notify(new ActivityNotification('appeal_'.$decision, ['appeal_id' => $appeal->id, 'note' => $note]));

            return $appeal;
        });
    }

    private function removeTarget($target, User $moderator, string $reason, ContentReport $report): void
    {
        if ($target instanceof Video) {
            $this->videos->remove($target, $moderator, $reason, $report->reason->value, $report->id);
        } elseif ($target instanceof Comment) {
            $target->update(['status' => 'hidden']);
            $action = $this->recordAction($moderator, $target, 'hide_comment', $reason, $report->id);
            $target->user->notify(new ActivityNotification('comment_hidden', [
                'comment_id' => $target->id, 'reason' => $reason, 'moderation_action_id' => $action->id,
            ]));
        } elseif ($target instanceof User) {
            $this->restrict($target, $moderator, $reason, 7, $report->id);
        }
    }

    private function ownerOf($target): User
    {
        return $target instanceof User ? $target : $target->user;
    }

    private function isAffected(User $user, ModerationAction $action): bool
    {
        $target = $action->target()->withoutGlobalScopes()->first();

        return $target instanceof User ? $target->id === $user->id : ($target?->user_id === $user->id);
    }

    private function guardStaffTarget(User $user, User $moderator): void
    {
        if ($user->id === $moderator->id) {
            throw new DomainError('cannot_moderate_self', 'You cannot apply this action to your own account.', 403);
        }
        if ($user->hasPermission('admin.access') && ! $moderator->hasRole('super_admin')) {
            throw new DomainError('forbidden', 'Only a super admin can restrict staff accounts.', 403);
        }
    }

    private function recordAction(User $moderator, $target, string $action, ?string $reason, ?string $reportId = null): ModerationAction
    {
        return ModerationAction::create([
            'moderator_id' => $moderator->id,
            'target_type' => $target->getMorphClass(),
            'target_id' => $target->getKey(),
            'content_report_id' => $reportId,
            'action' => $action,
            'reason' => $reason,
        ]);
    }
}
