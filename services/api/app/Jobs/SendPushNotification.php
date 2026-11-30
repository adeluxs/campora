<?php

namespace App\Jobs;

use App\Services\Push\FcmClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public string $userId, public string $title, public string $body, public array $data = []) {}

    public function handle(FcmClient $fcm): void
    {
        $fcm->sendToUser($this->userId, $this->title, $this->body, $this->data);
    }
}
