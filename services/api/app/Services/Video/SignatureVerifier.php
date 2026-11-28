<?php

namespace App\Services\Video;

final class SignatureVerifier
{
    /**
     * Parse "k1=v1,k2=v2" signature headers and verify HMAC-SHA256 over "{timestamp}.{body}".
     */
    public static function verify(?string $header, string $body, ?string $secret, string $timeKey, string $sigKey, int $tolerance): bool
    {
        if (! $header || ! $secret) {
            return false;
        }
        $parts = [];
        foreach (explode(',', $header) as $pair) {
            [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, null);
            if ($k !== null && $v !== null) {
                $parts[$k][] = $v;
            }
        }
        $time = $parts[$timeKey][0] ?? null;
        if (! $time || ! ctype_digit($time) || abs(time() - (int) $time) > $tolerance) {
            return false;
        }
        $expected = hash_hmac('sha256', $time.'.'.$body, $secret);
        foreach ($parts[$sigKey] ?? [] as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return true;
            }
        }

        return false;
    }

    public static function sign(string $body, string $secret, int $time, string $timeKey, string $sigKey): string
    {
        return "{$timeKey}={$time},{$sigKey}=".hash_hmac('sha256', $time.'.'.$body, $secret);
    }
}
