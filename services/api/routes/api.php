<?php

use App\Http\Controllers\Api\V1\Admin\CampusAdminController;
use App\Http\Controllers\Api\V1\Admin\ModerationAdminController;
use App\Http\Controllers\Api\V1\Admin\OverviewController;
use App\Http\Controllers\Api\V1\Admin\UserAdminController;
use App\Http\Controllers\Api\V1\Admin\VerificationReviewController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CampusEventController;
use App\Http\Controllers\Api\V1\ChallengeController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\DiscoverController;
use App\Http\Controllers\Api\V1\FeedController;
use App\Http\Controllers\Api\V1\InteractionController;
use App\Http\Controllers\Api\V1\LocalUploadController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\SafetyController;
use App\Http\Controllers\Api\V1\StudioController;
use App\Http\Controllers\Api\V1\UniversityController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Controllers\Api\V1\VideoController;
use App\Http\Controllers\Api\V1\VideoWebhookController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/health', function () {
        $db = rescue(fn () => DB::select('select 1') ? 'ok' : 'down', 'down', false);

        return response()->json([
            'success' => true,
            'service' => 'campora-api',
            'status' => $db === 'ok' ? 'ok' : 'degraded',
            'checks' => ['database' => $db],
        ], $db === 'ok' ? 200 : 503);
    })->name('health');

    // ── Public (anonymous allowed; personalised when a token is sent) ──────────────────────────
    Route::middleware('throttle:public')->group(function (): void {
        Route::get('/feed/for-you', [FeedController::class, 'forYou'])->name('feed.for-you');
        Route::get('/discover', [DiscoverController::class, 'index'])->name('discover');
        Route::get('/categories', [DiscoverController::class, 'categories'])->name('categories');
        Route::get('/search', [DiscoverController::class, 'search'])->middleware('throttle:search')->name('search');
        Route::get('/hashtags/{tag}', [DiscoverController::class, 'hashtag'])->name('hashtags.show');
        Route::get('/universities', [UniversityController::class, 'index'])->name('universities.index');
        Route::get('/universities/{university}', [UniversityController::class, 'show'])->name('universities.show');
        Route::get('/universities/{university}/feed', [UniversityController::class, 'feed'])->name('universities.feed');
        Route::get('/users/{username}', [ProfileController::class, 'show'])->name('users.show');
        Route::get('/users/{username}/videos', [ProfileController::class, 'videos'])->name('users.videos');
        Route::get('/users/{username}/followers', [ProfileController::class, 'followers'])->name('users.followers');
        Route::get('/users/{username}/following', [ProfileController::class, 'following'])->name('users.following');
        Route::get('/videos/{video}', [VideoController::class, 'show'])->name('videos.show');
        Route::get('/videos/{video}/comments', [CommentController::class, 'index'])->name('videos.comments.index');
        Route::post('/videos/{video}/views', [InteractionController::class, 'view'])->middleware('throttle:views')->name('videos.views');
        Route::post('/videos/{video}/share', [InteractionController::class, 'share'])->name('videos.share');
        Route::get('/events', [CampusEventController::class, 'index'])->name('events.index');
        Route::get('/events/{event}', [CampusEventController::class, 'show'])->name('events.show');
        Route::get('/challenges', [ChallengeController::class, 'index'])->name('challenges.index');
        Route::get('/challenges/{challenge}', [ChallengeController::class, 'show'])->name('challenges.show');
    });

    // ── Authentication ──────────────────────────────────────────────────────────────────────
    Route::prefix('auth')->name('auth.')->middleware('throttle:auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])->name('register');
        Route::post('/login', [AuthController::class, 'login'])->name('login');
        Route::post('/google', [AuthController::class, 'google'])->name('google');
        Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->name('password.forgot');
        Route::post('/password/reset', [AuthController::class, 'resetPassword'])->name('password.reset');
    });

    // ── Self-hosted video uploads (tus). The URL token is a per-upload capability issued to the signed-in creator.
    Route::match(['head', 'get'], '/uploads/{token}', [LocalUploadController::class, 'head'])->middleware('throttle:upload-chunks')->name('uploads.head');
    Route::patch('/uploads/{token}', [LocalUploadController::class, 'patch'])->middleware('throttle:upload-chunks')->name('uploads.patch');

    // ── Provider webhooks (signature-verified, idempotent) ──────────────────────────────────
    Route::post('/webhooks/video/{provider}', VideoWebhookController::class)->middleware('throttle:webhooks')->name('webhooks.video');

    // ── Signed evidence link (signature + permission both required) ─────────────────────────
    Route::get('/admin/verification-documents/{document}', [VerificationReviewController::class, 'document'])
        ->middleware(['signed:relative', 'auth:sanctum', 'permission:verifications.review'])->name('admin.verification-documents.show');

    // ── Authenticated ───────────────────────────────────────────────────────────────────────
    Route::middleware(['auth:sanctum', 'throttle:authenticated'])->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/auth/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:otp')->name('auth.email.verify');
        Route::post('/auth/email/resend', [AuthController::class, 'resendEmailCode'])->middleware('throttle:otp')->name('auth.email.resend');
        Route::post('/auth/password/change', [AuthController::class, 'changePassword'])->name('auth.password.change');
        Route::get('/auth/sessions', [AuthController::class, 'sessions'])->name('auth.sessions');
        Route::delete('/auth/sessions/{id}', [AuthController::class, 'revokeSession'])->whereNumber('id')->name('auth.sessions.revoke');
        Route::delete('/me', [AuthController::class, 'deleteAccount'])->name('me.delete');

        Route::patch('/me/profile', [ProfileController::class, 'update'])->name('me.profile');
        Route::patch('/me/settings', [ProfileController::class, 'updateSettings'])->name('me.settings');
        Route::post('/me/creator', [ProfileController::class, 'becomeCreator'])->middleware('active')->name('me.creator');
        Route::get('/me/videos', [VideoController::class, 'mine'])->name('me.videos');
        Route::get('/me/bookmarks', [InteractionController::class, 'bookmarks'])->name('me.bookmarks');
        Route::get('/me/studio', [StudioController::class, 'overview'])->name('me.studio');
        Route::get('/me/moderation-decisions', [SafetyController::class, 'decisions'])->name('me.decisions');
        Route::get('/me/events', [CampusEventController::class, 'mine'])->name('me.events');

        Route::get('/feed/following', [FeedController::class, 'following'])->name('feed.following');
        Route::get('/universities/{university}/directory', [UniversityController::class, 'directory'])->name('universities.directory');

        Route::get('/verifications', [VerificationController::class, 'index'])->name('verifications.index');
        Route::post('/verifications', [VerificationController::class, 'store'])->middleware(['active', 'throttle:verification'])->name('verifications.store');
        Route::post('/verifications/{verification}/confirm-email', [VerificationController::class, 'confirmEmail'])->middleware('throttle:otp')->name('verifications.confirm');
        Route::post('/verifications/{verification}/resubmit', [VerificationController::class, 'resubmit'])->middleware(['active', 'throttle:verification'])->name('verifications.resubmit');
        Route::post('/verifications/{verification}/cancel', [VerificationController::class, 'cancel'])->name('verifications.cancel');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');
        Route::post('/devices', [NotificationController::class, 'registerDevice'])->name('devices.store');
        Route::delete('/devices', [NotificationController::class, 'unregisterDevice'])->name('devices.destroy');

        Route::post('/appeals/{action}', [SafetyController::class, 'appeal'])->name('appeals.store');
        Route::post('/reports', [SafetyController::class, 'report'])->middleware('throttle:reports')->name('reports.store');

        // Write actions blocked for restricted / suspended accounts.
        Route::middleware('active')->group(function (): void {
            Route::post('/videos/upload-sessions', [VideoController::class, 'createUpload'])->middleware('throttle:uploads')->name('videos.upload');
            Route::post('/videos/{video}/uploaded', [VideoController::class, 'uploaded'])->name('videos.uploaded');
            Route::patch('/videos/{video}', [VideoController::class, 'update'])->name('videos.update');
            Route::post('/videos/{video}/publish', [VideoController::class, 'publish'])->name('videos.publish');
            Route::delete('/videos/{video}', [VideoController::class, 'destroy'])->name('videos.destroy');

            Route::middleware('throttle:interactions')->group(function (): void {
                Route::put('/videos/{video}/like', [InteractionController::class, 'like'])->name('videos.like');
                Route::delete('/videos/{video}/like', [InteractionController::class, 'unlike'])->name('videos.unlike');
                Route::put('/videos/{video}/bookmark', [InteractionController::class, 'bookmark'])->name('videos.bookmark');
                Route::delete('/videos/{video}/bookmark', [InteractionController::class, 'unbookmark'])->name('videos.unbookmark');
                Route::post('/videos/{video}/not-interested', [InteractionController::class, 'notInterested'])->name('videos.not-interested');
                Route::put('/users/{username}/follow', [ProfileController::class, 'follow'])->name('users.follow');
                Route::delete('/users/{username}/follow', [ProfileController::class, 'unfollow'])->name('users.unfollow');
            });
            Route::post('/videos/{video}/comments', [CommentController::class, 'store'])->middleware('throttle:comments')->name('videos.comments.store');
            Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');

            Route::put('/users/{username}/block', [ProfileController::class, 'block'])->name('users.block');
            Route::delete('/users/{username}/block', [ProfileController::class, 'unblock'])->name('users.unblock');
            Route::put('/users/{username}/mute', [ProfileController::class, 'mute'])->name('users.mute');
            Route::delete('/users/{username}/mute', [ProfileController::class, 'unmute'])->name('users.unmute');

            Route::post('/events', [CampusEventController::class, 'store'])->middleware('throttle:reports')->name('events.store');
            Route::post('/challenges/{challenge}/entries', [ChallengeController::class, 'enter'])->name('challenges.enter');
        });

        // ── Administration (role-based permissions) ───────────────────────────────────────
        Route::prefix('admin')->name('admin.')->middleware('permission:admin.access')->group(function (): void {
            Route::get('/overview', [OverviewController::class, 'index'])->name('overview');

            Route::middleware('permission:users.manage')->group(function (): void {
                Route::get('/users', [UserAdminController::class, 'index'])->name('users.index');
                Route::get('/users/{user}', [UserAdminController::class, 'show'])->name('users.show');
                Route::post('/users/{user}/restrict', [UserAdminController::class, 'restrict'])->name('users.restrict');
                Route::post('/users/{user}/suspend', [UserAdminController::class, 'suspend'])->name('users.suspend');
                Route::post('/users/{user}/restore', [UserAdminController::class, 'restore'])->name('users.restore');
                Route::post('/users/{user}/creator-verification', [UserAdminController::class, 'verifyCreator'])->name('users.creator');
            });
            Route::put('/users/{user}/roles', [UserAdminController::class, 'syncRoles'])->middleware('permission:roles.manage')->name('users.roles');

            Route::middleware('permission:verifications.review')->group(function (): void {
                Route::get('/verifications', [VerificationReviewController::class, 'index'])->name('verifications.index');
                Route::get('/verifications/{verification}', [VerificationReviewController::class, 'show'])->name('verifications.show');
                Route::post('/verifications/{verification}/decision', [VerificationReviewController::class, 'decide'])->name('verifications.decide');
            });

            Route::middleware('permission:reports.manage')->group(function (): void {
                Route::get('/reports', [ModerationAdminController::class, 'reports'])->name('reports.index');
                Route::post('/reports/{report}/resolve', [ModerationAdminController::class, 'resolveReport'])->name('reports.resolve');
            });
            Route::middleware('permission:videos.moderate')->group(function (): void {
                Route::get('/videos', [ModerationAdminController::class, 'videoQueue'])->name('videos.queue');
                Route::post('/videos/{video}/approve', [ModerationAdminController::class, 'approveVideo'])->name('videos.approve');
                Route::post('/videos/{video}/remove', [ModerationAdminController::class, 'removeVideo'])->name('videos.remove');
            });
            Route::middleware('permission:appeals.review')->group(function (): void {
                Route::get('/appeals', [ModerationAdminController::class, 'appeals'])->name('appeals.index');
                Route::post('/appeals/{appeal}/decision', [ModerationAdminController::class, 'decideAppeal'])->name('appeals.decide');
            });

            Route::middleware('permission:universities.manage')->group(function (): void {
                Route::get('/universities', [CampusAdminController::class, 'universities'])->name('universities.index');
                Route::post('/universities', [CampusAdminController::class, 'storeUniversity'])->name('universities.store');
                Route::patch('/universities/{university}', [CampusAdminController::class, 'updateUniversity'])->name('universities.update');
            });
            Route::middleware('permission:events.manage')->group(function (): void {
                Route::get('/events', [CampusAdminController::class, 'events'])->name('events.index');
                Route::post('/events/{event}/decision', [CampusAdminController::class, 'decideEvent'])->name('events.decide');
            });
            Route::middleware('permission:challenges.manage')->group(function (): void {
                Route::get('/challenges', [CampusAdminController::class, 'challenges'])->name('challenges.index');
                Route::post('/challenges', [CampusAdminController::class, 'storeChallenge'])->name('challenges.store');
                Route::patch('/challenges/{challenge}', [CampusAdminController::class, 'updateChallenge'])->name('challenges.update');
                Route::post('/challenges/{challenge}/finalize', [CampusAdminController::class, 'finalizeChallenge'])->name('challenges.finalize');
            });
            Route::get('/audit-logs', [CampusAdminController::class, 'auditLogs'])->middleware('permission:audit.view')->name('audit');
        });
    });
});
