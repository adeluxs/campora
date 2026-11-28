<?php

namespace App\Notifications\Channels;

use App\Jobs\SendPushNotification;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Push\FcmClient;
use Illuminate\Notifications\Notification;

/** Queues an FCM push for notifications that implement toPush(), respecting the user's preferences. */
class PushChannel
{
    public function __construct(private readonly FcmClient $fcm) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! method_exists($notification, 'toPush') || ! $this->fcm->configured()) {
            return;
        }
        $message = $notification->toPush($notifiable);
        if (! $message) {
            return;
        }
        $prefs = $notifiable->settings?->notification_preferences ?? [];
        if (($prefs['push'] ?? true) === false || ($prefs[$message['kind']] ?? true) === false) {
            return;
        }
        if (! PushSubscription::where('user_id', $notifiable->id)->exists()) {
            return;
        }
        SendPushNotification::dispatch($notifiable->id, $message['title'], $message['body'], $message['data'] ?? []);
    }
}
