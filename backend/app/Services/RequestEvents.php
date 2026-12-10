<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\MarketplaceUpdate;
use Illuminate\Support\Facades\DB;

class RequestEvents
{
    public function record(object $job, User $actor, string $type, ?string $status = null, array $details = []): void
    {
        DB::table('request_events')->insert([
            'request_id' => $job->id,
            'actor_id' => $actor->id,
            'type' => $type,
            'from_status' => $type === 'created' ? null : $job->status,
            'to_status' => $status ?? $job->status,
            'details' => $details === [] ? null : json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    public function notify(int $user, string $type, int $job): void
    {
        $recipient = User::whereNull('suspended_at')->whereNotNull('email_verified_at')->find($user);
        $recipient?->notify((new MarketplaceUpdate($type, $job))->afterCommit());
    }

    public function notifyPool(object $job, RequestAccess $access): void
    {
        if ($job->category_id === null || $job->moderation_status !== 'approved') {
            return;
        }

        $access->workerPool($job->area_id, $job->category_id)->where('users.id', '!=', $job->customer_id)
            ->select('users.id')->chunkById(100, function ($workers) use ($job) {
                foreach ($workers as $worker) {
                    $this->notify($worker->id, 'request_available', $job->id);
                }
            }, 'users.id', 'id');
    }
}
