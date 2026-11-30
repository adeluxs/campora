<?php

namespace App\Support;

/** Opaque, tamper-evident cursors for keyset pagination. */
class Cursor
{
    public static function encode(array $values): string
    {
        $json = json_encode($values);
        $sig = substr(hash_hmac('sha256', $json, config('app.key')), 0, 16);

        return rtrim(strtr(base64_encode($json.'|'.$sig), '+/', '-_'), '=');
    }

    public static function decode(?string $cursor): ?array
    {
        if (! $cursor) {
            return null;
        }
        $raw = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($raw === false || ! str_contains($raw, '|')) {
            throw new DomainError('invalid_cursor', 'The pagination cursor is invalid.', 400);
        }
        [$json, $sig] = explode('|', $raw, 2);
        if (! hash_equals(substr(hash_hmac('sha256', $json, config('app.key')), 0, 16), $sig)) {
            throw new DomainError('invalid_cursor', 'The pagination cursor is invalid.', 400);
        }

        return json_decode($json, true);
    }
}
