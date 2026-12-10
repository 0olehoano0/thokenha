<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class MarketplaceUpdate extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [15, 60, 300];

    public function __construct(public readonly string $event, public readonly int $requestId) {}

    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if (config('services.expo.enabled')) {
            $channels[] = ExpoPushChannel::class;
        }

        return $channels;
    }

    public function toDatabase(object $notifiable): array
    {
        return ['event' => $this->event, 'request_id' => $this->requestId];
    }
}
