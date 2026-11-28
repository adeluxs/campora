<?php

namespace Tests;

use App\Models\User;
use App\Services\Video\SignatureVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = TestSeeder::class;

    protected function actingAsUser(?User $user = null): User
    {
        $user ??= User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    /** Post a correctly signed fake-provider webhook. */
    protected function fakeWebhook(array $payload, ?string $secret = null, ?int $time = null): TestResponse
    {
        $body = json_encode($payload);
        $sig = SignatureVerifier::sign($body, $secret ?? config('video.providers.fake.webhook_secret'), $time ?? time(), 't', 'v1');

        return $this->call('POST', '/api/v1/webhooks/video/fake', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_CAMPORA_SIGNATURE' => $sig, 'HTTP_ACCEPT' => 'application/json'], $body);
    }
}
