<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class ImageEncoding
{
    public function encode(UploadedFile|string $file, string $field, ?int $maxEdge = null): array
    {
        $dimensions = $file instanceof UploadedFile ? @getimagesize($file->getRealPath()) : @getimagesizefromstring($file);
        if (! $dimensions || $dimensions[0] * $dimensions[1] > 16000000) {
            $this->invalidImage($field);
        }

        [$extension, $mime, $decode, $encode] = match ($dimensions[2]) {
            IMAGETYPE_JPEG => ['jpg', 'image/jpeg', imagecreatefromjpeg(...), fn ($image) => imagejpeg($image, null, 88)],
            IMAGETYPE_PNG => ['png', 'image/png', imagecreatefrompng(...), fn ($image) => imagepng($image, null, 6)],
            IMAGETYPE_WEBP => ['webp', 'image/webp', imagecreatefromwebp(...), fn ($image) => imagewebp($image, null, 86)],
            default => $this->invalidImage($field),
        };
        $image = $file instanceof UploadedFile ? @$decode($file->getRealPath()) : @imagecreatefromstring($file);
        if (! $image) {
            $this->invalidImage($field);
        }
        if ($extension !== 'jpg') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }
        if ($maxEdge && max($dimensions[0], $dimensions[1]) > $maxEdge) {
            $scale = $maxEdge / max($dimensions[0], $dimensions[1]);
            $scaled = imagescale($image, max(1, (int) round($dimensions[0] * $scale)), max(1, (int) round($dimensions[1] * $scale)));
            if (! $scaled) {
                $this->invalidImage($field);
            }
            $image = $scaled;
            if ($extension !== 'jpg') {
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }
        }

        ob_start();
        try {
            if (! $encode($image)) {
                $this->invalidImage($field);
            }
            $content = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return [$content, $mime, $extension];
    }

    private function invalidImage(string $field): never
    {
        throw ValidationException::withMessages([$field => 'Ảnh không đọc được hoặc vượt quá 16 megapixel.']);
    }
}
