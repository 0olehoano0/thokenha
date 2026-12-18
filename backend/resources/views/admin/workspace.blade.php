@extends('admin.layout')

@section('content')
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="{{ route('admin.dashboard') }}">
            <span class="brand-mark" aria-hidden="true">TK</span>
            <span>Thợ Kề Nhà</span>
        </a>
        <nav class="section-nav" aria-label="Quản trị">
            <a href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>Tổng quan</a>
            <a href="{{ route('admin.requests.index') }}" @if(request()->routeIs('admin.requests.*')) aria-current="page" @endif>Tin đăng của khách</a>
            <a href="{{ route('admin.users.index') }}" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif>Tài khoản</a>
            <a href="{{ route('admin.workers.index') }}" @if(request()->routeIs('admin.workers.*')) aria-current="page" @endif>Hồ sơ thợ</a>
            <a href="{{ route('admin.news.index') }}" @if(request()->routeIs('admin.news.*')) aria-current="page" @endif>Tin tức</a>
            <a href="{{ route('admin.welcome-image.edit') }}" @if(request()->routeIs('admin.welcome-image.*')) aria-current="page" @endif>Ảnh bìa app</a>
        </nav>
        <div class="account">
            <span>{{ auth()->user()->name }}</span>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="button button-secondary" type="submit">Đăng xuất</button>
            </form>
        </div>
    </div>
</header>

<main class="dashboard">
    @if (session('status'))
        <p class="notice-success" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="notice-error workspace-errors" role="alert">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif
    @yield('workspace')
</main>
@endsection
