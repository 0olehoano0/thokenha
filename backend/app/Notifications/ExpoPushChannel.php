<?php

namespace App\Notifications;

use App\Jobs\SendExpoPush;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ExpoPushChannel
{
    public function send(User $user, MarketplaceUpdate $notification): void
    {
        $devices = DB::table('push_devices')->where('user_id', $user->id)->pluck('id');
        foreach ($devices as $device) {
            SendExpoPush::dispatch($device, $user->id, $notification->toDatabase($user));
        }
    }
}
