<?php

namespace App\Http\Controllers;

use App\Services\NewsPosts;
use App\Services\NewsThumbnails;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AdminNewsController extends Controller
{
    public function __construct(private NewsPosts $posts) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'status' => 'nullable|in:draft,published']);
        $query = DB::table('posts')->select(['id', 'title', 'slug', 'published_at', 'updated_at']);
        if (! empty($filters['q'])) {
            $query->where('title', 'like', '%'.$filters['q'].'%');
        }
        if (($filters['status'] ?? '') === 'published') {
            $query->whereNotNull('published_at');
        } elseif (($filters['status'] ?? '') === 'draft') {
            $query->whereNull('published_at');
        }

        return view('admin.news.index', ['posts' => $query->latest('id')->paginate(20)->withQueryString()]);
    }

    public function create(): View
    {
        return view('admin.news.form', ['post' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $title = $request->input('title');
        if (! $request->filled('slug') && is_string($title)) {
            $request->merge(['slug' => Str::slug($title)]);
        }
        $post = $this->posts->store($request);

        return to_route('admin.news.edit', $post->id)->with('status', 'Đã thêm tin tức.');
    }

    public function edit(int $news): View
    {
        return view('admin.news.form', ['post' => $this->posts->find($news)]);
    }

    public function thumbnail(int $news, NewsThumbnails $thumbnails): Response
    {
        return $thumbnails->response(DB::table('posts')->where('id', $news));
    }

    public function update(Request $request, int $news): RedirectResponse
    {
        $this->posts->update($request, $news);

        return to_route('admin.news.edit', $news)->with('status', 'Đã lưu tin tức.');
    }

    public function destroy(Request $request, int $news): RedirectResponse
    {
        $request->validate(['confirm' => 'accepted']);
        $this->posts->delete($news);

        return to_route('admin.news.index')->with('status', 'Đã xóa tin tức.');
    }
}
