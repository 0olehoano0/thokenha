<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ExpoPush
{
    public function token(int $device, int $user): ?string
    {
        return DB::table('push_devices')->join('personal_access_tokens', 'personal_access_tokens.id', '=', 'push_devices.access_token_id')
            ->join('users', 'users.id', '=', 'push_devices.user_id')
            ->where(['push_devices.id' => $device, 'push_devices.user_id' => $user])
            ->whereNull('users.suspended_at')->where('personal_access_tokens.expires_at', '>', now())
            ->value('push_devices.token');
    }

    public function post(string $operation, array $data): array
    {
        $request = Http::acceptJson()->connectTimeout(5)->timeout(10);
        if ($token = config('services.expo.access_token')) {
            $request->withToken($token);
        }
        $response = $request->post('https://exp.host/--/api/v2/push/'.$operation, $data);
        if (! $response->successful()) {
            throw new RuntimeException('Expo push returned HTTP '.$response->status());
        }

        return $response->json() ?? [];
    }

    public function handleError(int $device, int $user, array $result): string
    {
        $code = data_get($result, 'details.error', 'InvalidResponse');
        if ($code === 'DeviceNotRegistered') {
            DB::table('push_devices')->where(['id' => $device, 'user_id' => $user])->delete();
        }

        return is_string($code) && preg_match('/\A[A-Za-z]{1,50}\z/', $code) ? $code : 'InvalidResponse';
    }
}
