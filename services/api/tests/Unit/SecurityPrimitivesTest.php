<?php

namespace Tests\Unit;

use App\Services\Video\SignatureVerifier;
use App\Support\Cursor;
use App\Support\DomainError;
use Tests\TestCase;

class SecurityPrimitivesTest extends TestCase
{
    protected bool $seed = false;

    public function test_signature_verifier_accepts_valid_and_rejects_tampered_stale_or_missing(): void
    {
        $body = '{"id":"evt_1"}';
        $now = time();
        $header = SignatureVerifier::sign($body, 'secret', $now, 't', 'v1');

        $this->assertTrue(SignatureVerifier::verify($header, $body, 'secret', 't', 'v1', 300));
        $this->assertFalse(SignatureVerifier::verify($header, $body.' ', 'secret', 't', 'v1', 300), 'tampered body');
        $this->assertFalse(SignatureVerifier::verify($header, $body, 'other', 't', 'v1', 300), 'wrong secret');
        $this->assertFalse(SignatureVerifier::verify(SignatureVerifier::sign($body, 'secret', $now - 301, 't', 'v1'), $body, 'secret', 't', 'v1', 300), 'stale');
        $this->assertFalse(SignatureVerifier::verify(null, $body, 'secret', 't', 'v1', 300), 'missing header');
        $this->assertFalse(SignatureVerifier::verify($header, $body, null, 't', 'v1', 300), 'unconfigured secret');
        $this->assertFalse(SignatureVerifier::verify("t=abc,v1=zzz", $body, 'secret', 't', 'v1', 300), 'non-numeric time');
        // Rotation: any of several signatures may match.
        $this->assertTrue(SignatureVerifier::verify("t={$now},v1=bad,".explode(',', $header)[1], $body, 'secret', 't', 'v1', 300));
    }

    public function test_cursor_round_trips_and_rejects_tampering(): void
    {
        $c = Cursor::encode(['s' => '1.25', 'id' => 'abc']);
        $this->assertSame(['s' => '1.25', 'id' => 'abc'], Cursor::decode($c));
        $this->assertNull(Cursor::decode(null));

        $forged = rtrim(strtr(base64_encode(json_encode(['s' => '99', 'id' => 'abc']).'|0000000000000000'), '+/', '-_'), '=');
        $this->expectException(DomainError::class);
        Cursor::decode($forged);
    }
}
