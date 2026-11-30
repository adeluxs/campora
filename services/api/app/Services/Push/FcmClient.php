<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Firebase Cloud Messaging HTTP v1 sender. Authenticates with a service-account key (RS256 JWT → OAuth token),
 * so no extra SDK is needed. Invalid or expired device tokens are removed automatically.
 */
class FcmClient
{
    public function configured(): bool
    {
        return (bool) $this->credentials();
    }

    /** @return int number of devices the message was accepted for */
    public function sendToUser(string $userId, string $title, string $body, array $data = []): int
    {
        if (! $this->configured()) {
            return 0;
        }
        $sent = 0;
        foreach (PushSubscription::where('user_id', $userId)->get() as $sub) {
            $sent += (int) $this->send($sub, $title, $body, $data);
        }

        return $sent;
    }

    public function send(PushSubscription $sub, string $title, string $body, array $data = []): bool
    {
        $creds = $this->credentials();
        $response = Http::withToken($this->accessToken())->timeout(10)
            ->post("https://fcm.googleapis.com/v1/projects/{$creds['project_id']}/messages:send", [
                'message' => [
                    'token' => $sub->token,
                    'notification' => ['title' => $title, 'body' => $body],
                    // FCM data values must be strings.
                    'data' => array_map('strval', array_filter($data, fn ($v) => is_scalar($v))),
                    'android' => ['priority' => 'normal', 'notification' => ['channel_id' => 'activity']],
                    'apns' => ['payload' => ['aps' => ['sound' => 'default']]],
                ],
            ]);

        if ($response->successful()) {
            return true;
        }
        $code = $response->json('error.details.0.errorCode') ?? $response->json('error.status');
        if (in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true) || $response->status() === 404) {
            $sub->delete();
        } else {
            Log::warning('FCM send failed', ['status' => $response->status(), 'code' => $code]);
        }

        return false;
    }

    public function accessToken(): string
    {
        return Cache::remember('fcm:access_token', now()->addMinutes(50), function () {
            $creds = $this->credentials();
            $now = time();
            $segments = [
                $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])),
                $this->b64(json_encode([
                    'iss' => $creds['client_email'],
                    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                    'aud' => $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token',
                    'iat' => $now,
                    'exp' => $now + 3600,
                ])),
            ];
            openssl_sign(implode('.', $segments), $signature, $creds['private_key'], OPENSSL_ALGO_SHA256);
            $jwt = implode('.', $segments).'.'.$this->b64($signature);

            $res = Http::asForm()->timeout(10)->post($creds['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ])->throw();

            return $res->json('access_token');
        });
    }

    /** Service-account JSON, from FCM_CREDENTIALS as a file path or inline JSON. */
    private function credentials(): ?array
    {
        $raw = config('services.fcm.credentials');
        if (! $raw) {
            return null;
        }
        $json = str_starts_with(trim($raw), '{') ? $raw : (is_readable($raw) ? file_get_contents($raw) : null);
        $creds = $json ? json_decode($json, true) : null;
        if (! is_array($creds) || empty($creds['client_email']) || empty($creds['private_key'])) {
            return null;
        }
        $creds['project_id'] = config('services.fcm.project_id') ?: ($creds['project_id'] ?? null);

        return $creds['project_id'] ? $creds : null;
    }

    private function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}
