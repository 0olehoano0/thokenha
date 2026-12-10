@extends('admin.workspace')

@section('title', $account ? 'Sửa tài khoản' : 'Thêm tài khoản')

@section('workspace')
<a class="back-link" href="{{ $account ? route('admin.users.show', $account) : route('admin.users.index') }}">← Tài khoản</a>
<div class="page-heading"><h1>{{ $account ? 'Sửa tài khoản' : 'Thêm tài khoản' }}</h1></div>
<form class="panel editor" method="post" action="{{ $account ? route('admin.users.update', $account) : route('admin.users.store') }}">
    @csrf
    @if ($account) @method('PATCH') @endif
    <label>Họ tên <input name="name" required maxlength="120" autocomplete="off" value="{{ old('name', $account?->name) }}"></label>
    <label>Email <input name="email" type="email" required maxlength="254" autocomplete="off" value="{{ old('email', $account?->email) }}"></label>
    @if ($account && $account->hasVerifiedEmail())
        <p class="field-note">Khi đổi email, tài khoản cần được kích hoạt lại.</p>
    @endif
    <label>Số điện thoại <input name="phone" type="tel" maxlength="30" value="{{ old('phone', $account?->phone) }}"></label>
    <div class="form-grid">
        <label>Mật khẩu <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" @required(!$account)></label>
        <label>Xác nhận mật khẩu <input name="password_confirmation" type="password" minlength="8" maxlength="72" autocomplete="new-password" @required(!$account)></label>
    </div>
    @if ($account)
        <p class="field-note">Để trống mật khẩu nếu muốn giữ mật khẩu hiện tại.</p>
    @else
        <label class="check-row"><input type="checkbox" name="activate" value="1" @checked(old('activate'))> Kích hoạt ngay</label>
    @endif
    <div class="action-row"><button class="button button-primary" type="submit">{{ $account ? 'Lưu thay đổi' : 'Thêm tài khoản' }}</button></div>
</form>
@endsection
