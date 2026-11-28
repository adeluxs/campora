<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserSummaryResource;
use App\Http\Resources\VideoResource;
use App\Models\User;
use App\Models\VideoCategory;
use App\Services\Feed\FeedService;
use App\Services\InteractionService;
use App\Support\Cursor;
use App\Support\DomainError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function __construct(private readonly InteractionService $interactions, private readonly FeedService $feed) {}

    public function show(Request $request, string $username): JsonResponse
    {
        $user = $this->findVisible($request, $username);

        return response()->json(['success' => true, 'data' => new ProfileResource($user)]);
    }

    public function videos(Request $request, string $username): JsonResponse
    {
        $user = $this->findVisible($request, $username);
        $viewer = $request->user();
        if ($user->settings?->is_private && (! $viewer || ($viewer->id !== $user->id && ! $viewer->isFollowing($user->id)))) {
            return response()->json(['success' => true, 'data' => [], 'meta' => ['next_cursor' => null, 'private' => true]]);
        }
        $page = $this->feed->creator($user, $viewer, $request->query('cursor'));

        return response()->json(['success' => true, 'data' => VideoResource::collection($page['items']), 'meta' => ['next_cursor' => $page['next_cursor']]]);
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'username' => ['sometimes', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9_.]+$/i', Rule::unique('users')->ignore($user->id)],
            'bio' => ['sometimes', 'nullable', 'string', 'max:300'],
            'website' => ['sometimes', 'nullable', 'url:https', 'max:190'],
            'avatar_url' => ['sometimes', 'nullable', 'url:https', 'max:500'],
            'interests' => ['sometimes', 'array', 'max:10'],
            'interests.*' => ['string', Rule::in(VideoCategory::pluck('slug')->all())],
            'department' => ['sometimes', 'nullable', 'string', 'max:120'],
            'graduation_year' => ['sometimes', 'nullable', 'integer', 'between:2000,2100'],
        ]);

        DB::transaction(function () use ($user, $data) {
            $user->fill(collect($data)->only(['name'])->all());
            if (isset($data['username'])) {
                $user->username = strtolower($data['username']);
            }
            $user->save();
            $user->profile()->updateOrCreate(['user_id' => $user->id],
                collect($data)->only(['bio', 'website', 'avatar_url', 'interests', 'department', 'graduation_year'])->all());
        });

        return response()->json(['success' => true, 'data' => new MeResource($user->fresh(['profile', 'settings', 'university']))]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'is_private' => ['sometimes', 'boolean'],
            'comment_permission' => ['sometimes', Rule::in(['everyone', 'followers', 'nobody'])],
            'message_permission' => ['sometimes', Rule::in(['everyone', 'followers', 'nobody'])],
            'show_in_campus_directory' => ['sometimes', 'boolean'],
            'low_data_mode' => ['sometimes', 'boolean'],
            'theme' => ['sometimes', Rule::in(['system', 'dark', 'light'])],
            'notification_preferences' => ['sometimes', 'array'],
        ]);
        $request->user()->settings()->updateOrCreate(['user_id' => $request->user()->id], $data);

        return response()->json(['success' => true, 'data' => new MeResource($request->user()->fresh(['profile', 'settings', 'university']))]);
    }

    /** A viewer can become an independent creator. This never grants student privileges. */
    public function becomeCreator(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->email_verified_at) {
            throw new DomainError('email_unverified', 'Verify your email address first.', 403);
        }
        if ($user->account_type === AccountType::Viewer) {
            $user->forceFill(['account_type' => AccountType::Creator])->save();
        }

        return response()->json(['success' => true, 'data' => new MeResource($user->fresh(['profile', 'settings', 'university']))]);
    }

    public function follow(Request $request, string $username): JsonResponse
    {
        $target = $this->findVisible($request, $username);

        return response()->json(['success' => true, 'data' => ['following' => true, 'changed' => $this->interactions->follow($request->user(), $target)]]);
    }

    public function unfollow(Request $request, string $username): JsonResponse
    {
        $target = User::where('username', strtolower($username))->firstOrFail();

        return response()->json(['success' => true, 'data' => ['following' => false, 'changed' => $this->interactions->unfollow($request->user(), $target)]]);
    }

    public function block(Request $request, string $username): JsonResponse
    {
        $target = User::where('username', strtolower($username))->firstOrFail();
        $this->interactions->block($request->user(), $target);

        return response()->json(['success' => true]);
    }

    public function unblock(Request $request, string $username): JsonResponse
    {
        $target = User::where('username', strtolower($username))->firstOrFail();
        $this->interactions->unblock($request->user(), $target);

        return response()->json(['success' => true]);
    }

    public function mute(Request $request, string $username): JsonResponse
    {
        $target = User::where('username', strtolower($username))->firstOrFail();
        DB::table('mutes')->insertOrIgnore(['muter_id' => $request->user()->id, 'muted_id' => $target->id, 'created_at' => now()]);

        return response()->json(['success' => true]);
    }

    public function unmute(Request $request, string $username): JsonResponse
    {
        $target = User::where('username', strtolower($username))->firstOrFail();
        DB::table('mutes')->where('muter_id', $request->user()->id)->where('muted_id', $target->id)->delete();

        return response()->json(['success' => true]);
    }

    public function followers(Request $request, string $username): JsonResponse
    {
        return $this->connections($request, $username, 'followee_id', 'follower_id');
    }

    public function following(Request $request, string $username): JsonResponse
    {
        return $this->connections($request, $username, 'follower_id', 'followee_id');
    }

    private function connections(Request $request, string $username, string $anchor, string $other): JsonResponse
    {
        $user = $this->findVisible($request, $username);
        $viewer = $request->user();
        if ($user->settings?->is_private && (! $viewer || ($viewer->id !== $user->id && ! $viewer->isFollowing($user->id)))) {
            throw new DomainError('private_account', 'This account is private.', 403);
        }
        $q = DB::table('follows')->where($anchor, $user->id);
        if ($c = Cursor::decode($request->query('cursor'))) {
            $q->whereRaw("(created_at, {$other}) < (CAST(? AS timestamp), CAST(? AS uuid))", [$c['t'], $c['id']]);
        }
        $rows = $q->orderByDesc('created_at')->orderByDesc($other)->limit(31)->get();
        $more = $rows->count() > 30;
        $rows = $rows->take(30);
        $users = User::with(['profile', 'university'])->whereIn('id', $rows->pluck($other))->get()->keyBy('id');
        $last = $rows->last();

        return response()->json([
            'success' => true,
            'data' => $rows->map(fn ($r) => $users->get($r->{$other}))->filter()->map(fn ($u) => new UserSummaryResource($u))->values(),
            'meta' => ['next_cursor' => $more && $last ? Cursor::encode(['t' => $last->created_at, 'id' => $last->{$other}]) : null],
        ]);
    }

    private function findVisible(Request $request, string $username): User
    {
        $user = User::with(['profile', 'settings', 'university'])->where('username', strtolower($username))->firstOrFail();
        $viewer = $request->user();
        if ($user->status->value === 'suspended' || ($viewer && $viewer->id !== $user->id && $viewer->isBlockedEitherWay($user->id))) {
            abort(404);
        }

        return $user;
    }
}
