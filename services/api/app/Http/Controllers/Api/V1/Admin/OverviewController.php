<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OverviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $day = now()->subDay();
        $week = now()->subWeek();
        $published = DB::table('videos')->where('status', 'published')->whereNull('deleted_at')->count();
        $openReports = DB::table('content_reports')->where('status', 'open')->count();

        return response()->json(['success' => true, 'data' => [
            'users' => [
                'total' => DB::table('users')->whereNull('deleted_at')->count(),
                'new_24h' => DB::table('users')->where('created_at', '>=', $day)->count(),
                'daily_active' => DB::table('users')->where('last_seen_at', '>=', $day)->count(),
                'weekly_active' => DB::table('users')->where('last_seen_at', '>=', $week)->count(),
                'verified_students' => DB::table('users')->where('student_verified_until', '>', now())->count(),
                'restricted' => DB::table('users')->whereIn('status', ['restricted', 'suspended'])->count(),
            ],
            'content' => [
                'published_videos' => $published,
                'uploads_24h' => DB::table('videos')->where('created_at', '>=', $day)->count(),
                'active_creators_7d' => DB::table('videos')->where('published_at', '>=', $week)->distinct()->count('user_id'),
                'views_24h' => DB::table('video_views')->where('created_at', '>=', $day)->count(),
                'processing_failures_24h' => DB::table('videos')->where('status', 'failed')->where('updated_at', '>=', $day)->count(),
            ],
            'queues' => [
                'pending_verifications' => DB::table('student_verifications')->where('status', 'pending_review')->count(),
                'open_reports' => $openReports,
                'high_priority_reports' => DB::table('content_reports')->where('status', 'open')->where('priority', 'high')->count(),
                'flagged_videos' => DB::table('videos')->where('moderation_status', 'flagged')->whereNull('deleted_at')->count(),
                'open_appeals' => DB::table('content_appeals')->where('status', 'open')->count(),
                'pending_events' => DB::table('campus_events')->where('status', 'pending')->count(),
            ],
            'safety' => [
                'reports_per_1000_videos' => $published ? round(DB::table('content_reports')->where('created_at', '>=', now()->subDays(30))->count() / $published * 1000, 2) : 0,
            ],
            'recent_activity' => AuditLog::with('actor:id,username')->latest('created_at')->limit(10)->get()
                ->map(fn ($l) => ['action' => $l->action, 'actor' => $l->actor?->username, 'at' => $l->created_at->toIso8601String()]),
        ]]);
    }
}
