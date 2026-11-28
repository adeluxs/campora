<?php

use App\Enums\VideoStatus;
use App\Models\ContentReport;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoUploadSession;
use App\Services\Feed\FeedScorer;
use App\Services\Push\FcmClient;
use App\Services\Verification\StudentVerificationService;
use App\Services\Video\VideoService;
use App\Support\Audit;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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

Artisan::command('accounts:purge-deleted {--days=90}', function () {
    // Permanently removes accounts deleted more than N days ago (rows cascade: videos, comments, likes, follows...).
    // Accounts under an open safety report are kept until the report is resolved.
    $cutoff = now()->subDays((int) $this->option('days'));
    $held = ContentReport::where('status', 'open')->where('reportable_type', 'user')->pluck('reportable_id');
    $n = 0;
    User::onlyTrashed()->where('deleted_at', '<', $cutoff)->whereNotIn('id', $held)
        ->chunkById(100, function ($users) use (&$n) {
            foreach ($users as $user) {
                Audit::record('account.purged', null, ['user_id' => $user->id]);
                $user->forceDelete();
                $n++;
            }
        });
    $this->info("Purged {$n} deleted accounts.");
})->purpose('Permanently delete accounts that were deleted more than 90 days ago (privacy policy retention)');

Schedule::command('feed:score')->everyTenMinutes()->withoutOverlapping();
Schedule::command('videos:publish-scheduled')->everyMinute()->withoutOverlapping();
Schedule::command('videos:expire-uploads')->hourly();
Schedule::command('verifications:expire')->dailyAt('01:00');
Schedule::command('verifications:purge-evidence')->dailyAt('02:00');
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('accounts:purge-deleted')->dailyAt('03:00');

/*
 * ── Setup and diagnostics ──────────────────────────────────────────────────────────────────────────
 */

Artisan::command('campora:mail-test {email}', function (string $email) {
    Mail::raw('Campora mail is working. You can ignore this message.', function ($m) use ($email) {
        $m->to($email)->subject('Campora test email');
    });
    $this->info('Sent via the "'.config('mail.default').'" mailer to '.$email.'. Check the inbox (and spam folder).');
})->purpose('Send a test email using the configured mailer (e.g. Brevo SMTP)');

Artisan::command('campora:video-check {--register-webhook : Register this API\'s webhook URL with Cloudflare and print the signing secret}', function () {
    $provider = config('video.provider');
    $this->line("Video provider: <info>{$provider}</info>");
    if ($provider !== 'cloudflare') {
        $this->warn('This check currently supports Cloudflare Stream. Set VIDEO_PROVIDER=cloudflare to use it.');

        return 1;
    }
    $cfg = config('video.providers.cloudflare');
    foreach (['account_id' => 'CLOUDFLARE_ACCOUNT_ID', 'api_token' => 'CLOUDFLARE_STREAM_API_TOKEN'] as $key => $env) {
        if (empty($cfg[$key])) {
            $this->error("{$env} is not set.");

            return 1;
        }
    }
    $base = "https://api.cloudflare.com/client/v4/accounts/{$cfg['account_id']}/stream";
    $res = Http::withToken($cfg['api_token'])->get($base, ['limit' => 1]);
    if (! $res->successful() || ! $res->json('success')) {
        $this->error('Cloudflare rejected the credentials: '.$res->body());

        return 1;
    }
    $this->info('✓ Credentials work (Stream API reachable).');

    $webhookUrl = url('/api/v1/webhooks/video/cloudflare');
    if ($this->option('register-webhook')) {
        $hook = Http::withToken($cfg['api_token'])->put("{$base}/webhook", ['notificationUrl' => $webhookUrl]);
        if (! $hook->successful()) {
            $this->error('Webhook registration failed: '.$hook->body());

            return 1;
        }
        $this->info("✓ Webhook registered: {$webhookUrl}");
        $this->warn('Put this in .env, then run php artisan config:cache:');
        $this->line('CLOUDFLARE_STREAM_WEBHOOK_SECRET='.$hook->json('result.secret'));
    } else {
        $this->line("Webhook URL to register: {$webhookUrl}  (re-run with --register-webhook)");
        $this->line('Webhook secret configured: '.(empty($cfg['webhook_secret']) ? '<error>no</error>' : '<info>yes</info>'));
    }

    return 0;
})->purpose('Check Cloudflare Stream credentials and optionally register the webhook');

Artisan::command('campora:push-test {username}', function (string $username, FcmClient $fcm) {
    if (! $fcm->configured()) {
        $this->error('Firebase is not configured. Set FCM_CREDENTIALS (service-account JSON path) and FCM_PROJECT_ID.');

        return 1;
    }
    $user = User::where('username', strtolower($username))->firstOrFail();
    $n = $fcm->sendToUser($user->id, 'Campora test', 'Push notifications are working 🎉', ['kind' => 'test']);
    $this->info("Delivered to {$n} device(s).");

    return $n > 0 ? 0 : 1;
})->purpose('Send a test push notification to a user\'s registered devices');
