<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\VideoResource;
use App\Models\Video;
use App\Services\Feed\ViewerState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Creator studio analytics (PRD §Module 9). Earnings and payouts arrive with the creator-economy milestone. */
class StudioController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $request->validate(['days' => ['nullable', 'integer', 'in:7,28,90']]);
        $days = $request->integer('days', 28);
        $user = $request->user();
        $since = now()->subDays($days);
        $videoIds = Video::where('user_id', $user->id)->where('status', 'published')->pluck('id');

        $views = DB::table('video_views')->whereIn('video_id', $videoIds)->where('created_at', '>=', $since);
        $totals = (clone $views)->selectRaw('COUNT(*) as plays, COUNT(DISTINCT COALESCE(user_id::text, viewer_key)) as unique_viewers,
            SUM(CASE WHEN completed THEN 1 ELSE 0 END) as completions, COALESCE(SUM(watch_ms), 0) as watch_ms')->first();
        $likes = DB::table('likes')->whereIn('video_id', $videoIds)->where('created_at', '>=', $since)->count();
        $comments = DB::table('comments')->whereIn('video_id', $videoIds)->where('created_at', '>=', $since)->whereNull('deleted_at')->count();
        $shares = DB::table('shares')->whereIn('video_id', $videoIds)->where('created_at', '>=', $since)->count();
        $newFollowers = DB::table('follows')->where('followee_id', $user->id)->where('created_at', '>=', $since)->count();
        $plays = (int) $totals->plays;

        $daily = DB::table('video_views')->whereIn('video_id', $videoIds)->where('created_at', '>=', $since)
            ->selectRaw("to_char(date_trunc('day', created_at), 'YYYY-MM-DD') as day, COUNT(*) as plays")
            ->groupBy('day')->orderBy('day')->get();
        $followerGrowth = DB::table('follows')->where('followee_id', $user->id)->where('created_at', '>=', $since)
            ->selectRaw("to_char(date_trunc('day', created_at), 'YYYY-MM-DD') as day, COUNT(*) as followers")
            ->groupBy('day')->orderBy('day')->get();

        $top = Video::with(['user.profile', 'university', 'category', 'hashtags'])->whereIn('id', $videoIds)
            ->orderByDesc('views_count')->limit(5)->get();

        return response()->json(['success' => true, 'data' => [
            'period_days' => $days,
            'totals' => [
                'views' => $plays,
                'unique_viewers' => (int) $totals->unique_viewers,
                'followers' => $user->followers_count,
                'new_followers' => $newFollowers,
                'likes' => $likes,
                'comments' => $comments,
                'shares' => $shares,
                'engagement_rate' => $plays ? round(($likes + $comments + $shares) / $plays * 100, 2) : 0,
                'completion_rate' => $plays ? round($totals->completions / $plays * 100, 2) : 0,
                'watch_hours' => round($totals->watch_ms / 3_600_000, 2),
            ],
            'daily_views' => $daily,
            'follower_growth' => $followerGrowth,
            'top_videos' => VideoResource::collection(ViewerState::attach($top, $user)),
            'earnings' => ['available' => false, 'note' => 'Creator earnings and payouts launch with brand campaigns.'],
        ]]);
    }
}
