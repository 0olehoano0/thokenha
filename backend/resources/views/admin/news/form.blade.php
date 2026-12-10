@extends('admin.workspace')

@section('title', $post ? 'Sửa tin tức' : 'Thêm tin tức')

@section('workspace')
<a class="back-link" href="{{ route('admin.news.index') }}">← Tin tức</a>
<div class="page-heading"><h1>{{ $post ? 'Sửa tin tức' : 'Thêm tin tức' }}</h1></div>
<form class="panel editor editor-wide" method="post" enctype="multipart/form-data" action="{{ $post ? route('admin.news.update', $post->id) : route('admin.news.store') }}">
    @csrf
    @if ($post) @method('PATCH') @endif
    <label>Tiêu đề <input name="title" required maxlength="150" value="{{ old('title', $post?->title) }}"></label>
    <label>Đường dẫn <input name="slug" maxlength="150" @required($post) value="{{ old('slug', $post?->slug) }}" aria-describedby="slug-note"></label>
    <p class="field-note" id="slug-note">{{ $post ? 'Dùng chữ thường không dấu, số và dấu gạch nối.' : 'Có thể để trống để lấy đường dẫn từ tiêu đề.' }}</p>
    <label>Tóm tắt <textarea name="summary" rows="3" maxlength="500">{{ old('summary', $post?->summary) }}</textarea></label>
    @if ($post?->thumbnail_version)
        <img src="{{ route('admin.news.thumbnail', ['news' => $post->id, 'v' => $post->thumbnail_version]) }}" alt="Ảnh đại diện tin tức" width="150">
        <label class="check-row"><input type="checkbox" name="remove_thumbnail" value="1" @checked(old('remove_thumbnail'))> Gỡ ảnh hiện tại</label>
    @endif
    <label>Ảnh đại diện tin tức <input type="file" name="thumbnail" accept="image/jpeg,image/png,image/webp" aria-describedby="thumbnail-note"></label>
    <p class="field-note" id="thumbnail-note">Chọn một ảnh JPG, PNG hoặc WebP, tối đa 4 MB.</p>
    <label>Nội dung <textarea name="body" rows="12" maxlength="50000" required>{{ old('body', $post?->body) }}</textarea></label>
    <label>Trạng thái xuất bản
        <select name="published">
            <option value="0" @selected((string) old('published', $post?->published_at ? '1' : '0') === '0')>Bản nháp</option>
            <option value="1" @selected((string) old('published', $post?->published_at ? '1' : '0') === '1')>Xuất bản</option>
        </select>
    </label>
    <div class="action-row"><button class="button button-primary" type="submit">Lưu tin tức</button></div>
</form>

@if ($post)
    <details class="delete-panel">
        <summary>Xóa tin tức</summary>
        <form method="post" action="{{ route('admin.news.destroy', $post->id) }}">
            @csrf @method('DELETE')
            <p>Tin này sẽ bị xóa khỏi danh sách và khỏi API công khai.</p>
            <label class="check-row"><input type="checkbox" name="confirm" value="1" required> Tôi xác nhận xóa tin tức này</label>
            <button type="submit" class="button button-danger">Xóa tin tức</button>
        </form>
    </details>
@endif
@endsection
