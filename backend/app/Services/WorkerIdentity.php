<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkerIdentity
{
    private const IMAGE_FIELDS = ['front' => 'id_card_front', 'back' => 'id_card_back'];

    private const MAX_FILE_KB = 8192;

    public function __construct(private ImageEncoding $images) {}

    public function rules(): array
    {
        $upload = 'sometimes|nullable|file|mimetypes:image/jpeg,image/png,image/webp|mimes:jpg,jpeg,png,webp|max:'.self::MAX_FILE_KB;

        return [
            'phone' => 'sometimes|nullable|string|max:30',
            'permanent_address' => 'sometimes|nullable|string|max:500',
            'id_card_front' => $upload,
            'id_card_back' => $upload,
        ];
    }

    // Keep encrypted images in the same transaction as the profile update.
    public function save(User $worker, array $data): void
    {
        if (isset($data['phone']) && $worker->phone !== $data['phone']) {
            $worker->forceFill(['phone' => $data['phone']])->save();
        }
        $addresses = array_intersect_key($data, array_flip(['permanent_address', 'current_address']));
        $encrypted = array_map(fn ($address) => Crypt::encryptString($address), array_filter($addresses, fn ($address) => $address !== null));
        if ($encrypted !== []) {
            DB::table('worker_identity_details')->upsert([[
                'worker_id' => $worker->id,
                ...$encrypted,
            ]], ['worker_id'], array_keys($encrypted));
        }

        foreach (self::IMAGE_FIELDS as $side => $field) {
            if (! isset($data[$field])) {
                continue;
            }
            [$content, $mime] = $this->images->encode($data[$field], $field);
            if (strlen($content) > self::MAX_FILE_KB * 1024) {
                throw ValidationException::withMessages([$field => 'Ảnh sau xử lý lớn hơn 8 MB. Hãy chọn ảnh nhỏ hơn.']);
            }
            DB::table('worker_identity_images')->upsert([[
                'worker_id' => $worker->id, 'side' => $side, 'mime_type' => $mime,
                'encrypted_content' => Crypt::encryptString($content),
            ]], ['worker_id', 'side'], ['mime_type', 'encrypted_content']);
        }
    }

    public function metadata(int $worker): array
    {
        $addresses = DB::table('worker_identity_details')->where('worker_id', $worker)->first();
        $sides = DB::table('worker_identity_images')->where('worker_id', $worker)->pluck('side');

        return [
            'permanent_address' => isset($addresses->permanent_address) ? Crypt::decryptString($addresses->permanent_address) : null,
            'current_address' => isset($addresses->current_address) ? Crypt::decryptString($addresses->current_address) : null,
            'has_id_card_front' => $sides->contains('front'),
            'has_id_card_back' => $sides->contains('back'),
        ];
    }

    public function delete(int $worker): void
    {
        DB::table('worker_identity_images')->where('worker_id', $worker)->delete();
        DB::table('worker_identity_details')->where('worker_id', $worker)->delete();
    }

    public function image(User $viewer, int $worker, string $side): Response
    {
        abort_unless($viewer->is_admin || $viewer->id === $worker, 403);
        abort_unless(array_key_exists($side, self::IMAGE_FIELDS), 404);
        if ($viewer->id !== $worker) {
            User::findOrFail($worker);
        }
        $image = DB::table('worker_identity_images')->where(['worker_id' => $worker, 'side' => $side])->first();
        abort_unless($image, 404);

        return response(Crypt::decryptString($image->encrypted_content), 200, [
            'Content-Type' => $image->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
