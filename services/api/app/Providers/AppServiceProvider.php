<?php

namespace App\Providers;

use App\Models\CampusChallenge;
use App\Models\CampusEvent;
use App\Models\Comment;
use App\Models\ContentAppeal;
use App\Models\ContentReport;
use App\Models\StudentVerification;
use App\Models\University;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Models\Video;
use App\Services\Video\VideoProviderManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(VideoProviderManager::class);
    }

    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Stable, short morph names; never leak class names into the database or API.
        Relation::enforceMorphMap([
            'user' => User::class,
            'video' => Video::class,
            'comment' => Comment::class,
            'student_verification' => StudentVerification::class,
            'verification_document' => VerificationDocument::class,
            'content_report' => ContentReport::class,
            'content_appeal' => ContentAppeal::class,
            'campus_event' => CampusEvent::class,
            'campus_challenge' => CampusChallenge::class,
            'university' => University::class,
        ]);

        $uuid = '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}';
        foreach (['video', 'comment', 'verification', 'document', 'report', 'appeal', 'action', 'user', 'event'] as $param) {
            Route::pattern($param, $uuid);
        }

        $this->configureRateLimits();
    }

    private function configureRateLimits(): void
    {
        $by = fn (Request $r) => $r->user()?->id ?: $r->ip();

        RateLimiter::for('public', fn (Request $r) => Limit::perMinute(120)->by($by($r)));
        RateLimiter::for('authenticated', fn (Request $r) => Limit::perMinute(240)->by($by($r)));
        RateLimiter::for('auth', fn (Request $r) => [
            Limit::perMinute(10)->by('auth:'.$r->ip()),
            Limit::perMinute(5)->by('auth-login:'.strtolower((string) $r->input('login', $r->input('email', '')))),
        ]);
        RateLimiter::for('otp', fn (Request $r) => Limit::perMinute(6)->by('otp:'.$by($r)));
        RateLimiter::for('verification', fn (Request $r) => Limit::perHour(10)->by('verify:'.$by($r)));
        RateLimiter::for('uploads', fn (Request $r) => Limit::perHour(30)->by('upload:'.$by($r)));
        RateLimiter::for('interactions', fn (Request $r) => Limit::perMinute(120)->by('interact:'.$by($r)));
        RateLimiter::for('comments', fn (Request $r) => [Limit::perMinute(10)->by('comment:'.$by($r)), Limit::perDay(500)->by('comment-day:'.$by($r))]);
        RateLimiter::for('reports', fn (Request $r) => Limit::perHour(30)->by('report:'.$by($r)));
        RateLimiter::for('search', fn (Request $r) => Limit::perMinute(40)->by('search:'.$by($r)));
        RateLimiter::for('views', fn (Request $r) => Limit::perMinute(300)->by('views:'.$by($r)));
        RateLimiter::for('upload-chunks', fn (Request $r) => Limit::perMinute(240)->by('chunks:'.$r->ip()));
        RateLimiter::for('webhooks', fn (Request $r) => Limit::perMinute(600)->by('webhook:'.$r->ip()));
    }
}
