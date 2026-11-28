<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\User;
use App\Services\OtpService;
use App\Support\Audit;
use App\Support\DomainError;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9_.]+$/i', 'not_regex:/^\.|\.$|\.\./',
                Rule::unique('users', 'username')],
            'email' => ['required_without:phone', 'nullable', 'email:rfc', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['required_without:email', 'nullable', 'regex:/^\+?[0-9]{10,15}$/', Rule::unique('users', 'phone')],
            'password' => ['required', Password::min(8)->letters()->numbers()],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $minAge = config('campora.min_age');
        if (Carbon::parse($data['date_of_birth'])->age < $minAge) {
            throw new DomainError('age_ineligible', "You must be at least {$minAge} years old to join Campora.", 422);
        }
        if (in_array(strtolower($data['username']), $this->reservedUsernames(), true)) {
            throw new DomainError('username_reserved', 'That username is not available.');
        }

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'username' => strtolower($data['username']),
                'email' => isset($data['email']) ? strtolower($data['email']) : null,
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'date_of_birth' => $data['date_of_birth'],
            ]);
            $user->profile()->create([]);
            $user->settings()->create([]);

            return $user;
        });

        if ($user->email) {
            $this->otp->issue($user, 'email_verification', $user->email);
        }

        return $this->tokenResponse($user, $data['device_name'] ?? $request->userAgent(), 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:190'], // email, phone or username
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $login = strtolower(trim($data['login']));
        $user = User::where('email', $login)->orWhere('username', $login)->orWhere('phone', $data['login'])->first();

        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            throw new DomainError('invalid_credentials', 'Those details do not match our records.', 401);
        }
        if ($user->status->value === 'suspended') {
            throw new DomainError('account_suspended', 'This account has been suspended. Contact support to appeal.', 403);
        }

        return $this->tokenResponse($user, $data['device_name'] ?? $request->userAgent());
    }

    /** Google sign-in: the client obtains an ID token; we verify it with Google and match or create the user. */
    public function google(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_token' => ['required', 'string'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $clientIds = array_filter(explode(',', (string) config('services.google.client_ids')));
        if (! $clientIds) {
            throw new DomainError('google_not_configured', 'Google sign-in is not available yet.', 503);
        }
        $res = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $data['id_token']]);
        $claims = $res->json() ?? [];
        if (! $res->ok() || ! in_array($claims['aud'] ?? null, $clientIds, true)
            || ($claims['email_verified'] ?? 'false') !== 'true' || ! in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new DomainError('invalid_google_token', 'Google sign-in failed. Please try again.', 401);
        }

        $user = User::where('google_id', $claims['sub'])->orWhere('email', strtolower($claims['email']))->first();
        if (! $user) {
            if (empty($data['date_of_birth'])) {
                throw new DomainError('date_of_birth_required', 'Tell us your date of birth to finish signing up.', 422);
            }
            if (Carbon::parse($data['date_of_birth'])->age < config('campora.min_age')) {
                throw new DomainError('age_ineligible', 'You must be at least '.config('campora.min_age').' years old to join Campora.', 422);
            }
            $user = DB::transaction(function () use ($claims, $data) {
                $user = User::create([
                    'name' => $claims['name'] ?? 'Campora user',
                    'username' => $this->uniqueUsername($claims['email']),
                    'email' => strtolower($claims['email']),
                    'google_id' => $claims['sub'],
                    'date_of_birth' => $data['date_of_birth'],
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
                $user->profile()->create(['avatar_url' => $claims['picture'] ?? null]);
                $user->settings()->create([]);

                return $user;
            });
        } else {
            $user->forceFill(['google_id' => $claims['sub'], 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        }
        if ($user->status->value === 'suspended') {
            throw new DomainError('account_suspended', 'This account has been suspended. Contact support to appeal.', 403);
        }

        return $this->tokenResponse($user, $data['device_name'] ?? $request->userAgent());
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['profile', 'settings', 'university']);

        return response()->json(['success' => true, 'data' => new MeResource($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['success' => true]);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        if ($user->email_verified_at) {
            return response()->json(['success' => true, 'data' => ['already_verified' => true]]);
        }
        $this->otp->verify($user, 'email_verification', $data['code']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return response()->json(['success' => true]);
    }

    public function resendEmailCode(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->email || $user->email_verified_at) {
            throw new DomainError('nothing_to_verify', 'Your email is already verified.', 409);
        }
        $this->otp->issue($user, 'email_verification', $user->email);

        return response()->json(['success' => true]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $user = User::where('email', strtolower($data['email']))->first();
        if ($user) {
            try {
                $this->otp->issue($user, 'password_reset', $user->email);
            } catch (DomainError) {
                // Cool-down hit: respond identically so the endpoint does not reveal which emails exist.
            }
        }

        return response()->json(['success' => true, 'message' => 'If that email is registered, a reset code is on its way.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
            'password' => ['required', Password::min(8)->letters()->numbers()],
        ]);
        $user = User::where('email', strtolower($data['email']))->first();
        if (! $user) {
            throw new DomainError('otp_invalid', 'That code is incorrect.');
        }
        $this->otp->verify($user, 'password_reset', $data['code']);
        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        $user->tokens()->delete();
        Audit::record('auth.password_reset', $user, [], $user->id);

        return response()->json(['success' => true]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', Password::min(8)->letters()->numbers(), 'different:current_password'],
        ]);
        $user = $request->user();
        if ($user->password && ! Hash::check($data['current_password'], $user->password)) {
            throw new DomainError('invalid_credentials', 'Your current password is incorrect.', 422);
        }
        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return response()->json(['success' => true]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $current = $request->user()->currentAccessToken()->id;
        $tokens = $request->user()->tokens()->latest('last_used_at')->get()->map(fn ($t) => [
            'id' => $t->id,
            'device' => $t->name,
            'ip_address' => $t->ip_address,
            'last_used_at' => $t->last_used_at?->toIso8601String(),
            'created_at' => $t->created_at->toIso8601String(),
            'current' => $t->id === $current,
        ]);

        return response()->json(['success' => true, 'data' => $tokens]);
    }

    public function revokeSession(Request $request, int $id): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($id)->delete();
        abort_unless($deleted, 404);

        return response()->json(['success' => true]);
    }

    /** Account deletion: anonymise identity, remove tokens, soft delete. Videos are hidden with the account. */
    public function deleteAccount(Request $request): JsonResponse
    {
        $data = $request->validate(['password' => ['nullable', 'string'], 'confirm' => ['required', 'accepted']]);
        $user = $request->user();
        if ($user->password && ! Hash::check($data['password'] ?? '', $user->password)) {
            throw new DomainError('invalid_credentials', 'Your password is incorrect.', 422);
        }

        DB::transaction(function () use ($user) {
            Audit::record('account.deleted', $user, [], $user->id);
            $user->tokens()->delete();
            $user->videos()->update(['status' => 'removed']);
            $user->forceFill([
                'name' => 'Deleted user',
                'username' => 'deleted_'.Str::lower(Str::random(12)),
                'email' => null,
                'phone' => null,
                'google_id' => null,
                'password' => null,
                'date_of_birth' => null,
            ])->save();
            $user->profile()->update(['bio' => null, 'avatar_url' => null, 'website' => null, 'department' => null]);
            $user->verifications()->each(fn ($v) => $v->documents()->update(['purge_after' => now()]));
            $user->delete();
        });

        return response()->json(['success' => true]);
    }

    private function tokenResponse(User $user, ?string $device, int $status = 200): JsonResponse
    {
        $token = $user->createToken(Str::limit($device ?: 'device', 100, ''), ['*'], now()->addDays(60));
        $token->accessToken->forceFill(['ip_address' => request()->ip(), 'user_agent' => Str::limit((string) request()->userAgent(), 500, '')])->save();
        $user->load(['profile', 'settings', 'university']);

        return response()->json([
            'success' => true,
            'data' => ['token' => $token->plainTextToken, 'token_type' => 'Bearer', 'user' => new MeResource($user)],
        ], $status);
    }

    private function uniqueUsername(string $email): string
    {
        $base = Str::limit(preg_replace('/[^a-z0-9_]/', '', strtolower(Str::before($email, '@'))) ?: 'student', 20, '');
        $candidate = $base;
        while (User::withTrashed()->where('username', $candidate)->exists() || strlen($candidate) < 3) {
            $candidate = $base.random_int(100, 99999);
        }

        return $candidate;
    }

    private function reservedUsernames(): array
    {
        return ['admin', 'campora', 'support', 'help', 'moderator', 'official', 'api', 'www', 'root', 'staff', 'security'];
    }
}
