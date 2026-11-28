<?php

use App\Enums\VideoStatus;
use App\Models\Video;
use App\Models\VideoUploadSession;
use App\Services\Feed\FeedScorer;
use App\Services\Verification\StudentVerificationService;
use App\Services\Video\VideoService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('feed:score', function (FeedScorer $scorer) {
    $this->info('Rescored '.$scorer->rescore().' videos.');
})->purpose('Recompute For You rank scores for recent published videos');

Artisan::command('verifications:expire', function (StudentVerificationService $service) {
    $this->info('Expired '.$service->expireDue().' verifications.');
})->purpose('Expire approved student verifications past their revalidation date');

Artisan::command('verifications:purge-evidence', function (StudentVerificationService $service) {
    $this->info('Purged '.$service->purgeEvidence().' evidence files.');
})->purpose('Delete verification documents past their retention period');

Artisan::command('videos:publish-scheduled', function (VideoService $videos) {
    $count = 0;
    Video::where('status', VideoStatus::Ready)->where('publish_requested', true)->whereNotNull('scheduled_for')
        ->where('scheduled_for', '<=', now())->each(function (Video $video) use ($videos, &$count) {
            $video->update(['scheduled_for' => null]);
            $count += (int) $videos->tryPublish($video->fresh());
        });
    $this->info("Published {$count} scheduled videos.");
})->purpose('Publish videos whose scheduled time has arrived');

Artisan::command('videos:expire-uploads', function () {
    $stale = VideoUploadSession::whereNull('completed_at')->where('expires_at', '<', now()->subHour())->pluck('video_id');
    $n = Video::whereIn('id', $stale)->where('status', VideoStatus::AwaitingUpload)
        ->update(['status' => VideoStatus::Failed, 'failure_reason' => 'Upload was not completed in time.']);
    $this->info("Expired {$n} abandoned uploads.");
})->purpose('Mark abandoned upload sessions as failed');

Schedule::command('feed:score')->everyTenMinutes()->withoutOverlapping();
Schedule::command('videos:publish-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('videos:expire-uploads')->hourly();
Schedule::command('verifications:expire')->dailyAt('01:00');
Schedule::command('verifications:purge-evidence')->dailyAt('02:00');
Schedule::command('sanctum:prune-expired --hours=24')->daily();
