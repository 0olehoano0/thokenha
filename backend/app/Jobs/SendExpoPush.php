<?php

namespace App\Jobs;

use App\Services\ExpoPush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class SendExpoPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [15, 60, 300];

    public function __construct(private readonly int $device, private readonly int $user, private readonly array $data) {}

    public function handle(ExpoPush $expo): void
    {
        $token = $expo->token($this->device, $this->user);
        if (! $token || ! config('services.expo.enabled')) {
            return;
        }
        $ticket = $expo->post('send', [[
            'to' => $token,
            'title' => 'Thợ Kề Nhà',
            'body' => 'Bạn có cập nhật mới trong ứng dụng.',
            'data' => $this->data,
        ]])['data'][0] ?? [];

        if (isset($ticket['id']) && ($ticket['status'] ?? null) === 'ok') {
            CheckExpoReceipt::dispatch($this->device, $this->user, $ticket['id'])->delay(now()->addMinutes(15));

            return;
        }

        $error = $expo->handleError($this->device, $this->user, $ticket);
        if ($error === 'MessageRateExceeded') {
            throw new RuntimeException('Expo push temporarily rate limited.');
        }
        if ($error !== 'DeviceNotRegistered') {
            $this->fail(new RuntimeException('Expo push ticket rejected: '.$error));
        }
    }
}
