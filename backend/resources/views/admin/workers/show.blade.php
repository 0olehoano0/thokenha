@extends('admin.workspace')

@section('title', 'Duyệt hồ sơ thợ')

@section('workspace')
<a class="back-link" href="{{ route('admin.workers.index') }}">← Hồ sơ thợ</a>
<div class="page-heading">
    <div><h1>{{ $profile->display_name }}</h1><p class="subtitle">{{ $account->email }}</p></div>
    <div class="action-row">
        @include('admin.workers.status')
        <a class="button button-secondary" href="{{ route('admin.users.show', $account) }}">Xem tài khoản</a>
    </div>
</div>
<section class="panel profile-panel" aria-labelledby="worker-details">
    <h2 id="worker-details">Thông tin hồ sơ</h2>
    <dl class="details-grid">
        <div><dt>Người phụ trách</dt><dd>{{ $account->name }}</dd></div>
        <div><dt>Loại hồ sơ</dt><dd>{{ $profile->is_team ? 'Đội thợ' : 'Thợ cá nhân' }}</dd></div>
        <div><dt>Khu vực nhận việc</dt><dd>{{ $areas->join(', ') }}</dd></div>
        <div><dt>Chuyên môn</dt><dd>{{ $categories->join(', ') }}</dd></div>
        <div><dt>Số năm kinh nghiệm</dt><dd>{{ $profile->experience_years ?? 'Chưa cung cấp' }}</dd></div>
        <div><dt>Tình trạng nhận việc</dt><dd>{{ $profile->available ? 'Đang bật' : 'Tạm dừng' }}</dd></div>
        <div><dt>Trạng thái tài khoản</dt><dd>@include('admin.users.status')</dd></div>
        <div><dt>Cập nhật</dt><dd><x-admin.timestamp :value="$profile->updated_at" /></dd></div>
        @if ($profile->bio)
            <div class="detail-wide"><dt>Giới thiệu kinh nghiệm</dt><dd class="preserve-lines">{{ $profile->bio }}</dd></div>
        @endif
    </dl>
</section>
<section class="panel profile-panel" aria-labelledby="worker-identity">
    <h2 id="worker-identity">Thông tin xác minh</h2>
    <dl class="details-grid">
        <div><dt>Số điện thoại liên hệ</dt><dd>{{ $profile->phone ?? 'Chưa cung cấp' }}</dd></div>
        <div><dt>Địa chỉ thường trú</dt><dd class="preserve-lines">{{ $profile->permanent_address ?? 'Chưa cung cấp' }}</dd></div>
        <div><dt>Địa chỉ hiện tại</dt><dd class="preserve-lines">{{ $profile->current_address ?? 'Chưa cung cấp' }}</dd></div>
    </dl>
    <dl class="details-grid identity-photos">
        @foreach (['front' => 'Ảnh mặt trước CCCD', 'back' => 'Ảnh mặt sau CCCD'] as $side => $label)
            <div>
                <dt>{{ $label }}</dt>
                <dd>
                    @if ($profile->{'has_id_card_'.$side})
                        <button type="button" class="identity-photo-preview" aria-label="Phóng to {{ $label }}" aria-haspopup="dialog">
                            <img src="{{ route('admin.workers.identity', [$account->id, $side]) }}" alt="{{ $label }}" decoding="async">
                        </button>
                    @else
                        Chưa cung cấp
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
</section>
<dialog id="identity-photo-dialog" class="image-dialog" aria-labelledby="identity-photo-caption">
    <div class="image-dialog-content">
        <div class="image-dialog-heading">
            <h2 id="identity-photo-caption"></h2>
            <form method="dialog"><button class="button button-secondary" autofocus>Đóng</button></form>
        </div>
        <img alt="">
    </div>
</dialog>
<script src="{{ asset('admin-identity-photos.js') }}" defer></script>
<form class="panel editor profile-panel" method="post" action="{{ route('admin.workers.review', $account->id) }}">
    @csrf @method('PATCH')
    <h2>Kết quả duyệt</h2>
    @if (!$account->hasVerifiedEmail() || $account->suspended_at)
        <p class="subtitle">Mở <a href="{{ route('admin.users.show', $account) }}">trang tài khoản</a> để kích hoạt hoặc mở khóa trước khi duyệt hồ sơ.</p>
    @endif
    @php($reviewNote = old('review_note', $profile->review_note))
    <label>Ghi chú hoặc lý do từ chối <textarea name="review_note" rows="4" maxlength="2000">{{ is_string($reviewNote) ? $reviewNote : '' }}</textarea></label>
    <div class="action-row">
        <button class="button button-primary" type="submit" name="status" value="approved" @disabled(!$account->hasVerifiedEmail() || $account->suspended_at)>Duyệt hồ sơ</button>
        <button class="button button-secondary" type="submit" name="status" value="rejected">Từ chối</button>
    </div>
</form>
@endsection
