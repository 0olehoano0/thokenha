<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountActivity
{
    public static function record(User $user, string $action, string $source, ?User $actor = null): void
    {
        DB::table('account_activities')->insert([
            'user_id' => $user->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'source' => $source,
            'created_at' => now(),
        ]);
    }
}
