<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RequestPhotoStorage
{
    public function __construct(private ImageEncoding $images) {}

    public function store(int $request, UploadedFile $file): array
    {
        [$content, $mime, $extension] = $this->images->encode($file, 'photos');
        $path = 'requests/'.$request.'/'.Str::uuid().'.'.$extension;
        abort_unless(Storage::disk('local')->put($path, $content), 500, 'Không thể lưu ảnh.');

        return [$path, $mime];
    }
}
