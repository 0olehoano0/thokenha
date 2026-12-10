<?php

namespace App\Jobs;

use App\Services\ExpoPush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class CheckExpoReceipt implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [60, 180, 600];

    public function __construct(private readonly int $device, private readonly int $user, private readonly string $receipt) {}

    public function handle(ExpoPush $expo): void
    {
        if (! config('services.expo.enabled')) {
            return;
        }
        $receipt = $expo->post('getReceipts', ['ids' => [$this->receipt]])['data'][$this->receipt] ?? null;
        if (! $receipt) {
            throw new RuntimeException('Expo push receipt is not available yet.');
        }
        if (($receipt['status'] ?? null) !== 'ok') {
            $error = $expo->handleError($this->device, $this->user, $receipt);
            if ($error !== 'DeviceNotRegistered') {
                $this->fail(new RuntimeException('Expo push delivery failed: '.$error));
            }
        }
    }
}
