@extends('admin.workspace')

@section('title', 'Tin tức')

@section('workspace')
<div class="page-heading">
    <h1>Tin tức</h1>
    <a class="button button-primary" href="{{ route('admin.news.create') }}">Thêm tin tức</a>
</div>
<section class="panel" aria-label="Danh sách tin tức">
    <form class="filter-bar" method="get" action="{{ route('admin.news.index') }}">
        <label>Tìm tiêu đề <input type="search" name="q" value="{{ request('q') }}" maxlength="120"></label>
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả</option>
                <option value="draft" @selected(request('status') === 'draft')>Bản nháp</option>
                <option value="published" @selected(request('status') === 'published')>Đã xuất bản</option>
            </select>
        </label>
        <button class="button button-secondary" type="submit">Lọc</button>
    </form>
    <div class="table-scroll">
        <table>
            <thead><tr><th scope="col">Tiêu đề</th><th scope="col">Trạng thái</th><th scope="col">Cập nhật</th><th scope="col">Thao tác</th></tr></thead>
            <tbody>
                @forelse ($posts as $post)
                    <tr>
                        <td><a href="{{ route('admin.news.edit', $post->id) }}"><strong>{{ $post->title }}</strong></a><span class="cell-note">{{ $post->slug }}</span></td>
                        <td><span class="status-pill {{ $post->published_at ? '' : 'status-muted' }}">{{ $post->published_at ? 'Đã xuất bản' : 'Bản nháp' }}</span></td>
                        <td class="date-cell"><x-admin.timestamp :value="$post->updated_at" /></td>
                        <td><a href="{{ route('admin.news.edit', $post->id) }}">Sửa</a></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">Không tìm thấy tin tức phù hợp.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['items' => $posts])
</section>
@endsection
