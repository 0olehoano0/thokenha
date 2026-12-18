@extends('admin.workspace')

@section('title', 'Ảnh bìa ứng dụng')

@section('workspace')
<div class="page-heading"><h1>Ảnh bìa ứng dụng</h1></div>
<section class="panel editor editor-wide welcome-image-current" aria-label="Ảnh bìa hiện tại">
    <h2>Ảnh đang dùng</h2>
    @if ($hasImage)
        <img class="welcome-image-preview" src="{{ route('app.welcome-image') }}" width="640" height="360" alt="Ảnh bìa hiện tại của Thợ Kề Nhà">
        <form method="post" action="{{ route('admin.welcome-image.destroy') }}">
            @csrf @method('DELETE')
            <button class="button button-secondary" type="submit">Khôi phục ảnh mặc định</button>
        </form>
    @else
        <p class="field-note">Ứng dụng đang dùng ảnh mặc định.</p>
    @endif
</section>
<form class="panel editor editor-wide" method="post" enctype="multipart/form-data" action="{{ route('admin.welcome-image.update') }}">
    @csrf @method('PUT')
    <label>Ảnh bìa mới
        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-describedby="welcome-image-note" required>
    </label>
    <p class="field-note" id="welcome-image-note">Chọn ảnh ngang, ưu tiên tỷ lệ 16:9. JPEG, PNG hoặc WebP, tối đa 4 MB. Ảnh xuất hiện trên màn hình đăng nhập và trang chủ khi app tải lại.</p>
    <div class="action-row"><button class="button button-primary" type="submit">Lưu ảnh bìa</button></div>
</form>
@endsection
