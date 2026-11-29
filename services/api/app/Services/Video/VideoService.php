<?php

namespace App\Services\Video;

use App\Enums\ModerationStatus;
use App\Enums\VideoStatus;
use App\Models\Hashtag;
use App\Models\ModerationAction;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUploadSession;
use App\Models\WebhookEvent;
use App\Notifications\ActivityNotification;
use App\Services\Feed\FeedScorer;
use App\Support\DomainError;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VideoService
{
    public function __construct(private readonly VideoProviderManager $providers) {}

    /**
     * Steps 1–3 of the upload flow: check eligibility and limits, create the video record and return a
     * provider direct-upload URL. The client uploads the file straight to the provider.
     */
    public function createUploadSession(User $user, array $data): array
    {
        if (! $user->canPublishVideos()) {
            throw new DomainError('not_eligible_to_publish',
                'Verify your student status or switch to a creator account to publish videos.', 403);
        }

        $cfg = config('campora.video');
        if ($data['size_bytes'] > $cfg['max_upload_mb'] * 1024 * 1024) {
            throw new DomainError('file_too_large', "Videos can be at most {$cfg['max_upload_mb']} MB.");
        }
        if (isset($data['duration_seconds']) && ($data['duration_seconds'] < $cfg['min_duration_seconds']
            || $data['duration_seconds'] > $cfg['max_duration_seconds'])) {
            throw new DomainError('invalid_duration',
                "Videos must be between {$cfg['min_duration_seconds']} seconds and ".intdiv($cfg['max_duration_seconds'], 60).' minutes.');
        }
        $today = Video::withTrashed()->where('user_id', $user->id)->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= $cfg['daily_upload_limit']) {
            throw new DomainError('upload_limit_reached', 'You have reached today\'s upload limit. Try again tomorrow.', 429);
        }

        $provider = $this->providers->default();

        $resumable = (bool) ($data['resumable'] ?? false);

        return DB::transaction(function () use ($user, $provider, $cfg, $data, $resumable) {
            $video = Video::create(['user_id' => $user->id, 'provider' => $provider->name(), 'status' => VideoStatus::AwaitingUpload]);
            $ticket = ($resumable ? $provider->createResumableUpload($video, (int) $data['size_bytes'], $cfg['max_duration_seconds'], $data['file_name'] ?? 'video') : null)
                ?? $provider->createDirectUpload($video, $cfg['max_duration_seconds']);
            $video->update(['provider_upload_id' => $ticket->uploadId, 'provider_asset_id' => $ticket->assetId]);
            $session = VideoUploadSession::create([
                'video_id' => $video->id,
                'user_id' => $user->id,
                'provider' => $provider->name(),
                'provider_upload_id' => $ticket->uploadId,
                'upload_length' => (int) $data['size_bytes'],
                'expires_at' => $ticket->expiresAt,
            ]);

            return ['video' => $video, 'session' => $session, 'ticket' => $ticket];
        });
    }

    /** Client tells us the upload finished. We do not trust it for state beyond "processing"; the webhook decides. */
    public function markUploaded(Video $video): Video
    {
        if ($video->status === VideoStatus::AwaitingUpload) {
            $video->update(['status' => VideoStatus::Processing]);
            VideoUploadSession::where('video_id', $video->id)->update(['completed_at' => now()]);
        }

        return $video;
    }

    public function updateMetadata(Video $video, User $actor, array $data): Video
    {
        if (array_key_exists('university_id', $data) && $data['university_id'] !== null
            && ! $actor->isVerifiedStudentOf($data['university_id'])) {
            throw new DomainError('campus_tag_not_allowed', 'Only verified students can tag their own university.', 403);
        }

        return DB::transaction(function () use ($video, $data) {
            $video->fill(collect($data)->only([
                'caption', 'category_id', 'university_id', 'visibility', 'comment_permission', 'sound_title',
                'sound_attribution', 'location_label', 'scheduled_for',
            ])->all());
            $captionChanged = $video->isDirty('caption');
            $video->save();
            if ($captionChanged || array_key_exists('hashtags', $data)) {
                $this->syncHashtags($video, $data['hashtags'] ?? []);
                $this->syncMentions($video);
            }
            // A caption edit on a live video goes back through the automated gate.
            if ($captionChanged && $video->status === VideoStatus::Published) {
                $this->runModerationGate($video);
            }

            return $video->fresh(['hashtags']);
        });
    }

    public function requestPublish(Video $video): Video
    {
        if (in_array($video->status, [VideoStatus::Removed, VideoStatus::Failed], true)) {
            throw new DomainError('cannot_publish', 'This video cannot be published.', 409);
        }
        if ($video->scheduled_for && $video->scheduled_for->isFuture() && ! $video->user->is_creator_verified
            && ! $video->user->isVerifiedStudent()) {
            throw new DomainError('scheduling_not_eligible', 'Scheduling is available to verified creators and students.', 403);
        }
        $video->update(['publish_requested' => true]);
        if ($video->status === VideoStatus::Ready) {
            $this->tryPublish($video);
        }

        return $video->fresh();
    }

    /** Steps 6–9: verified webhook → idempotent state update → moderation gate → eligible for publication. */
    public function handleWebhook(string $providerName, Request $request): array
    {
        $provider = $this->providers->driver($providerName);
        if (! $provider->verifyWebhook($request)) {
            throw new DomainError('invalid_signature', 'Webhook signature verification failed.', 401);
        }
        $event = $provider->parseWebhook($request);
        if (! $event) {
            return ['status' => 'ignored'];
        }

        // ON CONFLICT DO NOTHING: safe inside transactions on PostgreSQL, unlike catching a unique violation.
        $inserted = WebhookEvent::query()->insertOrIgnore([
            'provider' => $providerName,
            'event_id' => $event->eventId,
            'type' => $event->type,
            'payload' => json_encode($request->json()->all()),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if (! $inserted) {
            return ['status' => 'duplicate'];
        }
        $record = WebhookEvent::where('provider', $providerName)->where('event_id', $event->eventId)->first();

        $video = $this->locateVideo($providerName, $event);
        if (! $video) {
            $record->update(['error' => 'video_not_found', 'processed_at' => now()]);

            return ['status' => 'unmatched'];
        }

        DB::transaction(function () use ($video, $event, $record) {
            $this->applyEvent($video, $event);
            $record->update(['processed_at' => now()]);
        });

        return ['status' => 'processed'];
    }

    /**
     * Apply a provider-neutral processing event. Used by verified webhooks (Cloudflare, Mux) and by the local
     * transcoding job when videos are stored on our own server.
     */
    public function applyEvent(Video $video, ProviderEvent $event): void
    {
        DB::transaction(function () use ($video, $event) {
            $video = Video::whereKey($video->id)->lockForUpdate()->first();
            if (! $video || (in_array($video->status, [VideoStatus::Removed, VideoStatus::Published], true) && $event->type !== ProviderEvent::FAILED)) {
                return;
            }
            match ($event->type) {
                ProviderEvent::ASSET_CREATED => $video->update(array_filter([
                    'provider_asset_id' => $event->assetId, 'status' => VideoStatus::Processing,
                ])),
                ProviderEvent::PROCESSING => $video->update(['status' => VideoStatus::Processing]),
                ProviderEvent::FAILED => $video->update(['status' => VideoStatus::Failed, 'failure_reason' => $event->failureReason ?? 'Processing failed']),
                ProviderEvent::READY => $this->applyReady($video, $event),
            };
        });
    }

    public function tryPublish(Video $video): bool
    {
        if ($video->status !== VideoStatus::Ready || ! $video->publish_requested) {
            return false;
        }
        if ($video->moderation_status === ModerationStatus::Pending) {
            $this->runModerationGate($video);
        }
        if ($video->moderation_status !== ModerationStatus::Approved) {
            return false;
        }
        if ($video->scheduled_for && $video->scheduled_for->isFuture()) {
            return false; // published by the videos:publish-scheduled command
        }

        DB::transaction(function () use ($video) {
            $video->update(['status' => VideoStatus::Published, 'published_at' => now()]);
            User::whereKey($video->user_id)->increment('videos_count');
            Hashtag::whereIn('id', $video->hashtags()->pluck('hashtags.id'))->increment('videos_count');
        });
        app(FeedScorer::class)->rescore($video->id);

        return true;
    }

    /**
     * Automated checks before distribution. Anything suspicious is flagged for a human rather than silently dropped.
     */
    public function runModerationGate(Video $video): void
    {
        $reasons = [];
        if (config('campora.moderation.require_manual_review')) {
            $reasons[] = 'manual review required by platform setting';
        }
        $caption = mb_strtolower((string) $video->caption);
        foreach (config('campora.moderation.flag_terms') as $term) {
            if ($term !== '' && str_contains($caption, mb_strtolower(trim($term)))) {
                $reasons[] = 'caption matched a review term';
                break;
            }
        }
        $owner = $video->user;
        if ($owner->created_at->gt(now()->subDay()) && $owner->videos()->where('moderation_status', 'removed')->exists()) {
            $reasons[] = 'new account with prior removals';
        }

        $status = $reasons ? ModerationStatus::Flagged : ModerationStatus::Approved;
        $video->update(['moderation_status' => $status]);
        ModerationAction::create([
            'moderator_id' => null,
            'target_type' => $video->getMorphClass(),
            'target_id' => $video->id,
            'action' => $status === ModerationStatus::Approved ? 'approve' : 'flag',
            'reason' => $reasons ? implode('; ', $reasons) : 'automated checks passed',
            'policy' => 'automated_gate',
        ]);
    }

    public function remove(Video $video, ?User $moderator, string $reason, ?string $policy = null, ?string $reportId = null): ModerationAction
    {
        return DB::transaction(function () use ($video, $moderator, $reason, $policy, $reportId) {
            $wasPublished = $video->status === VideoStatus::Published;
            $video->update(['status' => VideoStatus::Removed, 'moderation_status' => ModerationStatus::Removed]);
            if ($wasPublished) {
                User::whereKey($video->user_id)->where('videos_count', '>', 0)->decrement('videos_count');
            }
            $action = ModerationAction::create([
                'moderator_id' => $moderator?->id,
                'target_type' => $video->getMorphClass(),
                'target_id' => $video->id,
                'content_report_id' => $reportId,
                'action' => 'remove',
                'reason' => $reason,
                'policy' => $policy,
            ]);
            if ($moderator && $moderator->id !== $video->user_id) {
                $video->user->notify(new ActivityNotification('video_removed', [
                    'video_id' => $video->id, 'reason' => $reason, 'policy' => $policy, 'moderation_action_id' => $action->id,
                ]));
            }

            return $action;
        });
    }

    public function syncHashtags(Video $video, array $explicit = []): void
    {
        preg_match_all('/#([\p{L}\p{N}_]{2,100})/u', (string) $video->caption, $m);
        $tags = collect($m[1])->merge($explicit)
            ->map(fn ($t) => mb_strtolower(ltrim(trim($t), '#')))
            ->filter(fn ($t) => preg_match('/^[\p{L}\p{N}_]{2,100}$/u', $t))
            ->unique()->take(30);
        $ids = $tags->map(fn ($t) => Hashtag::firstOrCreate(['tag' => $t])->id);
        $video->hashtags()->sync($ids->all());
    }

    private function syncMentions(Video $video): void
    {
        preg_match_all('/@([A-Za-z0-9_.]{3,30})/', (string) $video->caption, $m);
        $ids = User::whereIn('username', array_map('strtolower', $m[1]))->pluck('id');
        DB::table('video_mentions')->where('video_id', $video->id)->delete();
        DB::table('video_mentions')->insert($ids->map(fn ($id) => ['video_id' => $video->id, 'user_id' => $id])->all());
    }

    private function applyReady(Video $video, ProviderEvent $e): void
    {
        $cfg = config('campora.video');
        if ($e->durationSeconds !== null && ($e->durationSeconds < $cfg['min_duration_seconds'] - 0.5
            || $e->durationSeconds > $cfg['max_duration_seconds'] + 0.5)) {
            $video->update(['status' => VideoStatus::Failed, 'failure_reason' => 'Video duration is outside the allowed range.']);

            return;
        }
        $video->update([
            'status' => VideoStatus::Ready,
            'provider_asset_id' => $e->assetId ?? $video->provider_asset_id,
            'playback_id' => $e->playbackId,
            'playback_url' => $e->playbackUrl,
            'thumbnail_url' => $video->thumbnail_url ?? $e->thumbnailUrl,
            'duration_seconds' => $e->durationSeconds,
            'width' => $e->width,
            'height' => $e->height,
        ]);
        $this->runModerationGate($video);
        $this->tryPublish($video->fresh());
    }

    private function locateVideo(string $provider, ProviderEvent $e): ?Video
    {
        $q = Video::where('provider', $provider);
        if ($e->videoId && Str::isUuid($e->videoId)) {
            if ($v = (clone $q)->whereKey($e->videoId)->first()) {
                return $v;
            }
        }
        if ($e->assetId && ($v = (clone $q)->where('provider_asset_id', $e->assetId)->first())) {
            return $v;
        }
        if ($e->uploadId) {
            return (clone $q)->where('provider_upload_id', $e->uploadId)->first();
        }

        return null;
    }
}
