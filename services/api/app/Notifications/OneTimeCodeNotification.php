<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Queued so SMTP latency never slows the request; requires a queue worker in production. */
class OneTimeCodeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $code, public readonly string $purpose) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = match ($this->purpose) {
            'institutional_email' => 'Confirm your student email for Campora',
            'password_reset' => 'Reset your Campora password',
            default => 'Your Campora verification code',
        };

        return (new MailMessage)
            ->subject($subject)
            ->line("Your code is: {$this->code}")
            ->line('It expires in '.config('campora.otp.ttl_minutes').' minutes. If you did not request this, you can ignore this email.');
    }
}
