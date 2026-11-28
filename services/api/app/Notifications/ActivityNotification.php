<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app activity notification (followed you, liked, commented, verification decided, moderation outcome).
 * Push delivery via FCM is added by a dedicated channel once credentials are configured.
 */
class ActivityNotification extends Notification
{
    public function __construct(public readonly string $kind, public readonly array $data) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind] + $this->data;
    }

    public function databaseType(object $notifiable): string
    {
        return $this->kind;
    }
}
