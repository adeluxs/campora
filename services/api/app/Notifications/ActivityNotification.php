<?php

namespace App\Notifications;

use App\Notifications\Channels\PushChannel;
use Illuminate\Notifications\Notification;

/**
 * In-app activity notification (followed you, liked, commented, verification decided, moderation outcome),
 * also delivered as a push notification when Firebase is configured and the user has a registered device.
 */
class ActivityNotification extends Notification
{
    public function __construct(public readonly string $kind, public readonly array $data) {}

    public function via(object $notifiable): array
    {
        return ['database', PushChannel::class];
    }

    public function toArray(object $notifiable): array
    {
        return ['kind' => $this->kind] + $this->data;
    }

    public function databaseType(object $notifiable): string
    {
        return $this->kind;
    }

    /** @return array{kind: string, title: string, body: string, data: array}|null */
    public function toPush(object $notifiable): ?array
    {
        $who = isset($this->data['actor']['username']) ? '@'.$this->data['actor']['username'] : 'Someone';
        [$title, $body] = match ($this->kind) {
            'new_follower' => ['New follower', "{$who} started following you"],
            'video_liked' => ['New like', "{$who} liked your video"],
            'video_commented' => ['New comment', "{$who}: ".($this->data['excerpt'] ?? 'commented on your video')],
            'comment_replied' => ['New reply', "{$who} replied to your comment"],
            'verification_approved' => ['You\'re verified 🎓', 'Your student status at '.($this->data['university'] ?? 'your campus').' is confirmed'],
            'verification_rejected', 'verification_needs_resubmission' => ['Verification update', 'Open Campora to see what the reviewer said'],
            'verification_expired' => ['Re-verify your student status', 'Your verification has expired'],
            'video_removed' => ['Your video was removed', 'See why and appeal in Campora'],
            'comment_hidden' => ['Your comment was hidden', 'See why and appeal in Campora'],
            'account_restricted', 'account_suspended' => ['Account update', 'Open Campora for details'],
            'appeal_upheld', 'appeal_overturned' => ['Appeal decided', 'Open Campora to see the outcome'],
            'event_approved' => ['Event approved', ($this->data['title'] ?? 'Your event').' is now on Campus Radar'],
            'event_rejected' => ['Event not approved', 'Open Campora for the reviewer note'],
            default => [null, null],
        };
        if (! $title) {
            return null;
        }

        return [
            'kind' => $this->kind,
            'title' => $title,
            'body' => mb_substr($body, 0, 180),
            'data' => array_filter([
                'kind' => $this->kind,
                'video_id' => $this->data['video_id'] ?? null,
                'comment_id' => $this->data['comment_id'] ?? null,
                'username' => $this->data['actor']['username'] ?? null,
            ]),
        ];
    }
}
