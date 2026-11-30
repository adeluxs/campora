<?php

namespace App\Services;

use App\Models\OneTimeCode;
use App\Models\User;
use App\Notifications\OneTimeCodeNotification;
use App\Support\DomainError;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

class OtpService
{
    public function issue(User $user, string $purpose, string $destination): OneTimeCode
    {
        $recent = OneTimeCode::where('user_id', $user->id)->where('purpose', $purpose)
            ->where('created_at', '>', now()->subSeconds(60))->exists();
        if ($recent) {
            throw new DomainError('otp_cooldown', 'Please wait a minute before requesting another code.', 429);
        }

        OneTimeCode::where('user_id', $user->id)->where('purpose', $purpose)->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = (string) random_int(100000, 999999);
        $otp = OneTimeCode::create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'destination' => $destination,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(config('campora.otp.ttl_minutes')),
        ]);

        // Codes for an institutional address go to that address, not the account email.
        Notification::route('mail', $destination)->notify(new OneTimeCodeNotification($code, $purpose));

        return $otp;
    }

    public function verify(User $user, string $purpose, string $code): OneTimeCode
    {
        $otp = OneTimeCode::where('user_id', $user->id)->where('purpose', $purpose)
            ->whereNull('consumed_at')->latest()->first();

        if (! $otp || $otp->expires_at->isPast()) {
            throw new DomainError('otp_expired', 'This code has expired. Request a new one.');
        }
        if ($otp->attempts >= config('campora.otp.max_attempts')) {
            throw new DomainError('otp_locked', 'Too many incorrect attempts. Request a new code.', 429);
        }
        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            throw new DomainError('otp_invalid', 'That code is incorrect.');
        }

        $otp->update(['consumed_at' => now()]);

        return $otp;
    }
}
