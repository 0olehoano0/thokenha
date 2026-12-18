<?php

namespace App\Http\Controllers;

use App\Services\ImageEncoding;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class WelcomeImageController extends Controller
{
    private const IMAGE_ID = 1;

    public function edit(): View
    {
        return view('admin.welcome-image', [
            'hasImage' => DB::table('app_welcome_images')->where('id', self::IMAGE_ID)->exists(),
        ]);
    }

    public function update(Request $request, ImageEncoding $images): RedirectResponse
    {
        $data = $request->validate([
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:4096',
        ], [
            'image.required' => 'Hãy chọn một ảnh bìa.',
            'image.mimes' => 'Ảnh phải là JPG, PNG hoặc WebP.',
            'image.max' => 'Ảnh không được vượt quá 4 MB.',
        ]);
        [$bytes, $mime] = $images->encode($data['image'], 'image', maxEdge: 1200);
        DB::table('app_welcome_images')->upsert([
            ['id' => self::IMAGE_ID, 'mime' => $mime, 'content' => base64_encode($bytes)],
        ], ['id'], ['mime', 'content']);

        return to_route('admin.welcome-image.edit')->with('status', 'Đã cập nhật ảnh bìa ứng dụng.');
    }

    public function destroy(): RedirectResponse
    {
        DB::table('app_welcome_images')->where('id', self::IMAGE_ID)->delete();

        return to_route('admin.welcome-image.edit')->with('status', 'Đã khôi phục ảnh bìa mặc định.');
    }

    public function show(Request $request): Response
    {
        $image = DB::table('app_welcome_images')->find(self::IMAGE_ID, ['mime', 'content']);
        $headers = ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'];
        if (! $image) {
            return response()->noContent(headers: $headers);
        }

        return $request->query('format') === 'inline'
            ? response()->json($image, headers: $headers)
            : response(base64_decode($image->content), headers: $headers + ['Content-Type' => $image->mime]);
    }
}
