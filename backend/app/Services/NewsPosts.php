<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NewsPosts
{
    public function __construct(private NewsThumbnails $thumbnails) {}

    public function publication(): Builder
    {
        return DB::table('posts')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function find(int $id): object
    {
        $post = $this->thumbnails->withVersion(DB::table('posts')->select('posts.*'))->find($id);
        abort_unless($post, 404);

        return $post;
    }

    public function store(Request $request): object
    {
        $data = $this->data($request);
        $thumbnail = $request->hasFile('thumbnail') ? $this->thumbnails->prepare($request->file('thumbnail')) : null;
        try {
            return DB::transaction(function () use ($request, $data, $thumbnail) {
                $id = DB::table('posts')->insertGetId($data + [
                    'author_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($thumbnail !== null) {
                    $this->thumbnails->save($id, $thumbnail);
                }

                return $this->find($id);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Đường dẫn này đã được sử dụng.']);
        }
    }

    public function update(Request $request, int $id): object
    {
        try {
            return DB::transaction(function () use ($request, $id) {
                $query = DB::table('posts')->where('id', $id);
                $post = $query->lockForUpdate()->first();
                abort_unless($post, 404);
                $query->update($this->data($request, $post) + ['updated_at' => now()]);
                if ($request->hasFile('thumbnail')) {
                    $this->thumbnails->save($id, $this->thumbnails->prepare($request->file('thumbnail')));
                } elseif ($request->boolean('remove_thumbnail')) {
                    $this->thumbnails->remove($id);
                }

                return $this->find($id);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => 'Đường dẫn này đã được sử dụng.']);
        }
    }

    public function delete(int $id): void
    {
        abort_unless(DB::table('posts')->where('id', $id)->delete(), 404);
    }

    private function data(Request $request, ?object $post = null): array
    {
        $required = $post ? 'sometimes|required' : 'required';
        $slug = Rule::unique('posts', 'slug');
        $data = $request->validate([
            'title' => $required.'|string|max:150',
            'slug' => [$required, 'string', 'max:150', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $post ? $slug->ignore($post->id) : $slug],
            'summary' => 'nullable|string|max:500',
            'body' => $required.'|string|max:50000',
            'published' => 'sometimes|boolean',
            'thumbnail' => 'sometimes|nullable|file|mimes:jpg,jpeg,png,webp|max:4096',
            'remove_thumbnail' => 'sometimes|boolean',
        ], [
            'title.required' => 'Cần nhập tiêu đề.',
            'slug.required' => 'Cần nhập đường dẫn.',
            'slug.regex' => 'Đường dẫn chỉ dùng chữ thường không dấu, số và dấu gạch nối.',
            'slug.unique' => 'Đường dẫn này đã được sử dụng.',
            'body.required' => 'Cần nhập nội dung.',
        ]);
        if (array_key_exists('published', $data)) {
            $data['published_at'] = $data['published'] ? ($post?->published_at ?? now()) : null;
            unset($data['published']);
        }
        unset($data['thumbnail'], $data['remove_thumbnail']);

        return $data;
    }
}
