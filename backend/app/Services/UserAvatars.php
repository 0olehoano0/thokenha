<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class UserAvatars
{
    public const RULES = [
        'avatar' => 'sometimes|required|prohibits:avatar_base64|file|mimes:jpg,jpeg,png,webp|max:4096',
        'avatar_base64' => 'sometimes|required|string|max:5592408',
    ];

    public function __construct(private ImageEncoding $images) {}

    public function prepare(array $data): ?array
    {
        $file = $data['avatar'] ?? null;
        if (isset($data['avatar_base64'])) {
            $file = base64_decode($data['avatar_base64'], strict: true);
            if ($file === false || $file === '' || strlen($file) > 4 * 1024 * 1024) {
                throw ValidationException::withMessages(['avatar_base64' => 'Ảnh đại diện không hợp lệ hoặc vượt quá 4 MB.']);
            }
        }
        if ($file === null) {
            return null;
        }

        [$content, $mime] = $this->images->encode($file, 'avatar', maxEdge: 768);
        if (strlen($content) > 4 * 1024 * 1024) {
            throw ValidationException::withMessages(['avatar' => 'Ảnh đại diện phải nhỏ hơn hoặc bằng 4 MB.']);
        }

        return ['content' => base64_encode($content), 'mime' => $mime, 'version' => (string) Str::uuid()];
    }

    public function save(User $user, array $avatar): void
    {
        DB::table('user_avatars')->upsert([['user_id' => $user->id, ...$avatar]], ['user_id'], ['content', 'mime', 'version']);
    }

    public function account(User $user): array
    {
        $version = DB::table('user_avatars')->where('user_id', $user->id)->value('version');

        return [
            ...$user->toArray(),
            'worker_status' => DB::table('worker_profiles')->where('user_id', $user->id)->value('status'),
            'avatar_url' => $version ? route('account.avatar', ['v' => $version], absolute: false) : null,
        ];
    }

    public function show(User $user, bool $inline = false): Response
    {
        $avatar = DB::table('user_avatars')->where('user_id', $user->id)->first(['content', 'mime']);
        abort_unless($avatar, 404);

        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        return $inline
            ? response()->json($avatar, headers: $headers)
            : response(base64_decode($avatar->content), headers: $headers + ['Content-Type' => $avatar->mime]);
    }
}
