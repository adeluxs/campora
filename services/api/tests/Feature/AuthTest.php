<?php

namespace Tests\Feature;

use App\Models\OneTimeCode;
use App\Models\User;
use App\Models\Video;
use App\Notifications\OneTimeCodeNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    private function payload(array $over = []): array
    {
        return array_merge([
            'name' => 'Ada Obi', 'username' => 'ada_obi', 'email' => 'ada@example.com',
            'password' => 'secret123', 'date_of_birth' => now()->subYears(20)->toDateString(),
        ], $over);
    }

    public function test_registration_returns_token_and_sends_email_code(): void
    {
        Notification::fake();
        $res = $this->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

        $res->assertJsonPath('data.user.username', 'ada_obi')->assertJsonPath('data.user.email_verified', false)
            ->assertJsonPath('data.user.can_publish', false);
        $this->assertNotEmpty($res->json('data.token'));
        Notification::assertSentTo(new AnonymousNotifiable, OneTimeCodeNotification::class,
            fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'ada@example.com');
    }

    public function test_registration_enforces_minimum_age_and_reserved_names(): void
    {
        $this->postJson('/api/v1/auth/register', $this->payload(['date_of_birth' => now()->subYears(12)->toDateString()]))
            ->assertStatus(422)->assertJsonPath('error.code', 'age_ineligible');
        $this->postJson('/api/v1/auth/register', $this->payload(['username' => 'admin']))
            ->assertStatus(422)->assertJsonPath('error.code', 'username_reserved');
    }

    public function test_email_verification_with_otp(): void
    {
        $code = null;
        Notification::fake();
        $token = $this->postJson('/api/v1/auth/register', $this->payload())->json('data.token');
        Notification::assertSentTo(new AnonymousNotifiable, OneTimeCodeNotification::class, function ($n) use (&$code) {
            $code = $n->code;

            return true;
        });

        $this->withToken($token)->postJson('/api/v1/auth/email/verify', ['code' => '000000'])->assertStatus(422)
            ->assertJsonPath('error.code', 'otp_invalid');
        $this->withToken($token)->postJson('/api/v1/auth/email/verify', ['code' => $code])->assertOk();
        $this->assertNotNull(User::where('username', 'ada_obi')->first()->email_verified_at);
    }

    public function test_otp_locks_after_too_many_attempts(): void
    {
        Notification::fake();
        $token = $this->postJson('/api/v1/auth/register', $this->payload())->json('data.token');
        OneTimeCode::query()->update(['attempts' => 5]);
        $this->withToken($token)->postJson('/api/v1/auth/email/verify', ['code' => '123456'])->assertStatus(429)
            ->assertJsonPath('error.code', 'otp_locked');
    }

    public function test_login_with_username_email_and_bad_password(): void
    {
        User::factory()->create(['username' => 'tunde', 'email' => 'tunde@example.com', 'password' => 'secret123']);
        $this->postJson('/api/v1/auth/login', ['login' => 'tunde', 'password' => 'secret123'])->assertOk();
        $this->postJson('/api/v1/auth/login', ['login' => 'TUNDE@example.com', 'password' => 'secret123'])->assertOk();
        $this->postJson('/api/v1/auth/login', ['login' => 'tunde', 'password' => 'wrong'])->assertStatus(401)
            ->assertJsonPath('error.code', 'invalid_credentials');
    }

    public function test_suspended_users_cannot_log_in(): void
    {
        User::factory()->create(['username' => 'banned', 'password' => 'secret123', 'status' => 'suspended']);
        $this->postJson('/api/v1/auth/login', ['login' => 'banned', 'password' => 'secret123'])->assertStatus(403);
    }

    public function test_password_reset_revokes_tokens_and_does_not_reveal_accounts(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'kemi@example.com']);
        $user->createToken('phone');
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nobody@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'kemi@example.com'])->assertOk();
        $code = null;
        Notification::assertSentTo(new AnonymousNotifiable, OneTimeCodeNotification::class, function ($n) use (&$code) {
            $code = $n->code;

            return true;
        });
        $this->postJson('/api/v1/auth/password/reset', ['email' => 'kemi@example.com', 'code' => $code, 'password' => 'newpass456'])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['login' => 'kemi@example.com', 'password' => 'newpass456'])->assertOk();
    }

    public function test_sessions_can_be_listed_and_revoked(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $a = $this->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => 'secret123', 'device_name' => 'Pixel'])->json('data.token');
        $this->postJson('/api/v1/auth/login', ['login' => $user->username, 'password' => 'secret123', 'device_name' => 'Laptop']);
        $sessions = $this->withToken($a)->getJson('/api/v1/auth/sessions')->assertOk()->json('data');
        $this->assertCount(2, $sessions);
        $other = collect($sessions)->firstWhere('current', false);
        $this->withToken($a)->deleteJson('/api/v1/auth/sessions/'.$other['id'])->assertOk();
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_account_deletion_anonymises_and_hides_profile(): void
    {
        $user = $this->actingAsUser(User::factory()->create(['username' => 'leaving', 'password' => 'secret123']));
        $this->deleteJson('/api/v1/me', ['password' => 'secret123', 'confirm' => true])->assertOk();
        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->getJson('/api/v1/users/leaving')->assertNotFound();
        $this->assertNull(User::withTrashed()->find($user->id)->email);
    }

    public function test_public_profile_never_exposes_private_fields(): void
    {
        User::factory()->create(['username' => 'public_person', 'email' => 'secret@example.com', 'phone' => '+2348000000000']);
        $json = $this->getJson('/api/v1/users/public_person')->assertOk()->getContent();
        $this->assertStringNotContainsString('secret@example.com', $json);
        $this->assertStringNotContainsString('2348000000000', $json);
        $this->assertStringNotContainsString('date_of_birth', $json);
    }

    public function test_protected_routes_require_authentication_with_json_error(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_deleted_accounts_are_purged_after_retention_period(): void
    {
        $old = User::factory()->create();
        Video::factory()->published()->create(['user_id' => $old->id]);
        $old->delete();
        $old->forceFill(['deleted_at' => now()->subDays(91)])->saveQuietly();
        $recent = User::factory()->create();
        $recent->delete();

        $this->artisan('accounts:purge-deleted')->assertSuccessful();
        $this->assertNull(User::withTrashed()->find($old->id));
        $this->assertNotNull(User::withTrashed()->find($recent->id));
        $this->assertSame(0, Video::withTrashed()->where('user_id', $old->id)->count());
    }
}
