<?php

namespace App\Http\Controllers;

use App\Services\NewsPosts;
use App\Services\NewsThumbnails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class PostController extends Controller
{
    public function __construct(private NewsPosts $posts, private NewsThumbnails $thumbnails) {}

    public function published(): JsonResponse
    {
        $query = $this->posts->publication()->select(['id', 'title', 'slug', 'summary', 'published_at']);

        return response()->json($this->thumbnails->withVersion($query)
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(20)->through($this->article(...)));
    }

    public function read(Request $request, string $slug): JsonResponse|Response
    {
        if ($request->boolean('thumbnail')) {
            return $this->thumbnails->response($this->posts->publication()->where('slug', $slug));
        }

        $query = $this->posts->publication()->select(['id', 'title', 'slug', 'summary', 'body', 'published_at']);
        $post = $this->thumbnails->withVersion($query)->where('slug', $slug)->first();
        abort_unless($post, 404);

        return response()->json($this->article($post));
    }

    public function index(): JsonResponse
    {
        return response()->json(DB::table('posts')->orderByDesc('id')->paginate(20));
    }

    public function show(int $post): JsonResponse
    {
        return response()->json($this->posts->find($post));
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json($this->posts->store($request), 201);
    }

    public function update(Request $request, int $post): JsonResponse
    {
        return response()->json($this->posts->update($request, $post));
    }

    public function destroy(int $post): JsonResponse
    {
        $this->posts->delete($post);

        return response()->json(status: 204);
    }

    private function article(object $post): object
    {
        $post->thumbnail_url = $post->thumbnail_version
            ? route('posts.read', ['slug' => $post->slug, 'thumbnail' => 1, 'v' => $post->thumbnail_version], absolute: false)
            : null;
        unset($post->thumbnail_version);

        return $post;
    }
}
