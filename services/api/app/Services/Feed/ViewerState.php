<?php

namespace App\Services\Feed;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Batch-loads per-viewer flags (liked, bookmarked, following creator) for a page of videos. */
class ViewerState
{
    public static function attach(Collection $videos, ?User $viewer): Collection
    {
        if (! $viewer || $videos->isEmpty()) {
            return $videos->each(fn ($v) => $v->setAttribute('viewer', ['liked' => false, 'bookmarked' => false, 'following' => false]));
        }
        $ids = $videos->pluck('id');
        $liked = DB::table('likes')->where('user_id', $viewer->id)->whereIn('video_id', $ids)->pluck('video_id')->flip();
        $saved = DB::table('bookmarks')->where('user_id', $viewer->id)->whereIn('video_id', $ids)->pluck('video_id')->flip();
        $following = DB::table('follows')->where('follower_id', $viewer->id)
            ->whereIn('followee_id', $videos->pluck('user_id')->unique())->pluck('followee_id')->flip();

        return $videos->each(fn ($v) => $v->setAttribute('viewer', [
            'liked' => $liked->has($v->id),
            'bookmarked' => $saved->has($v->id),
            'following' => $following->has($v->user_id),
        ]));
    }
}
