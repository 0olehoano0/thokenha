<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class NewsThumbnails
{
    public function __construct(private ImageEncoding $images) {}

    public function withVersion(Builder $posts): Builder
    {
        return $posts->addSelect(['thumbnail_version' => DB::table('post_thumbnails')->select('version')
            ->whereColumn('post_id', 'posts.id')]);
    }

    public function prepare(UploadedFile|string $file): array
    {
        [$content, $mime] = $this->images->encode($file, 'thumbnail', maxEdge: 560);

        return ['content' => base64_encode($content), 'mime' => $mime, 'version' => (string) Str::uuid()];
    }

    public function save(int $id, array $thumbnail): void
    {
        DB::table('post_thumbnails')->upsert([['post_id' => $id, ...$thumbnail]], ['post_id'], ['content', 'mime', 'version']);
    }

    public function remove(int $id): void
    {
        DB::table('post_thumbnails')->where('post_id', $id)->delete();
    }

    public function response(Builder $posts): Response
    {
        $image = DB::table('post_thumbnails')->whereIn('post_id', $posts->select('posts.id'))->first(['mime', 'content']);
        abort_unless($image, 404);

        return response(base64_decode($image->content), headers: [
            'Content-Type' => $image->mime,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
