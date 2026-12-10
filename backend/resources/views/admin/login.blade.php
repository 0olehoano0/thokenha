@extends('admin.layout')

@section('title', 'Đăng nhập quản trị')
@section('body-class', 'login-page')

@section('content')
<main class="login-shell">
    <div class="login-brand">
        <span class="brand-mark" aria-hidden="true">TK</span>
        <div>
            <p class="brand-name">Thợ Kề Nhà</p>
            <p class="subtitle">Quản trị nội bộ</p>
        </div>
    </div>

    <section class="login-card" aria-labelledby="login-heading">
        <h1 id="login-heading">Đăng nhập</h1>
        <p class="subtitle">Dùng tài khoản quản trị đã được kích hoạt.</p>

        @if ($errors->any())
            <div id="login-errors" class="notice-error" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form action="{{ route('login.store') }}" method="post" class="login-form">
            @csrf
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username"
                required maxlength="254" @error('email') aria-invalid="true" aria-describedby="login-errors" @enderror>

            <label for="password">Mật khẩu</label>
            <input id="password" name="password" type="password" autocomplete="current-password"
                required maxlength="72" @error('password') aria-invalid="true" aria-describedby="login-errors" @enderror>

            <button class="button button-primary" type="submit">Đăng nhập</button>
        </form>
        <p class="subtitle"><a href="{{ route('workers.register') }}">Đăng ký làm thợ</a></p>
    </section>
</main>
@endsection
