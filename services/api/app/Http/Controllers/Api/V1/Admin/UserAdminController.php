<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\Role;
use App\Models\User;
use App\Services\ModerationService;
use App\Support\Audit;
use App\Support\DomainError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserAdminController extends Controller
{
    public function __construct(private readonly ModerationService $moderation) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['active', 'restricted', 'suspended'])]]);
        $users = User::with(['profile', 'university', 'roles'])
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('username', 'ilike', "%{$t}%")
                ->orWhere('name', 'ilike', "%{$t}%")->orWhere('email', 'ilike', "%{$t}%")))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->boolean('students'), fn ($q) => $q->where('student_verified_until', '>', now()))
            ->latest()->paginate(30);

        return response()->json(['success' => true, 'data' => collect($users->items())->map(fn (User $u) => [
            'id' => $u->id, 'username' => $u->username, 'name' => $u->name, 'email' => $u->email,
            'account_type' => $u->account_type->value, 'status' => $u->status->value,
            'is_verified_student' => $u->isVerifiedStudent(), 'university' => $u->university?->short_name,
            'roles' => $u->roles->pluck('name'), 'videos' => $u->videos_count, 'followers' => $u->followers_count,
            'created_at' => $u->created_at->toIso8601String(), 'last_seen_at' => $u->last_seen_at?->toIso8601String(),
        ]), 'meta' => ['page' => $users->currentPage(), 'total' => $users->total()]]);
    }

    public function show(User $user): JsonResponse
    {
        Audit::record('admin.user_viewed', $user);
        $user->load(['profile', 'settings', 'university', 'roles']);

        return response()->json(['success' => true, 'data' => (new MeResource($user))->resolve() + [
            'verifications' => $user->verifications()->latest()->get(['id', 'university_id', 'method', 'status', 'decided_at', 'expires_at']),
        ]]);
    }

    public function restrict(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'days' => ['required', 'integer', 'between:1,365']]);
        $this->moderation->restrict($user, $request->user(), $data['reason'], $data['days']);

        return response()->json(['success' => true]);
    }

    public function suspend(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->moderation->suspend($user, $request->user(), $data['reason']);

        return response()->json(['success' => true]);
    }

    public function restore(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->moderation->restoreUser($user, $request->user(), $data['reason'] ?? null);

        return response()->json(['success' => true]);
    }

    public function verifyCreator(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['verified' => ['required', 'boolean']]);
        $user->forceFill(['is_creator_verified' => $data['verified']])->save();
        Audit::record('admin.creator_verification', $user, ['verified' => $data['verified']]);

        return response()->json(['success' => true]);
    }

    /** Role changes require roles.manage (super admin by default). */
    public function syncRoles(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'roles' => ['present', 'array'],
            'roles.*.name' => ['required', Rule::exists('roles', 'name')],
            'roles.*.university_id' => ['nullable', 'uuid', Rule::exists('universities', 'id')],
        ]);
        if ($user->id === $request->user()->id) {
            throw new DomainError('cannot_change_own_roles', 'Ask another administrator to change your roles.', 403);
        }
        $sync = [];
        foreach ($data['roles'] as $r) {
            $sync[Role::where('name', $r['name'])->value('id')] = ['university_id' => $r['university_id'] ?? null];
        }
        $before = $user->roles()->pluck('name');
        $user->roles()->sync($sync);
        Audit::record('admin.roles_changed', $user, ['before' => $before, 'after' => collect($data['roles'])->pluck('name')]);

        return response()->json(['success' => true]);
    }
}
