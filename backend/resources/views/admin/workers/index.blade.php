@extends('admin.workspace')

@section('title', 'Hồ sơ thợ')

@section('workspace')
<div class="page-heading">
    <h1>Hồ sơ thợ</h1>
    <a class="button button-secondary" href="{{ route('workers.register') }}">Mở trang đăng ký thợ</a>
</div>
@if ($activeAreaCount === 0 || !$hasCategories)
    <p class="notice-success">Để nhận hồ sơ mới, cần mở ít nhất một khu vực và một chuyên môn.</p>
@endif
<section class="panel profile-panel" aria-label="Khu vực nhận đăng ký">
    <h2>Khu vực nhận đăng ký</h2>
    <p class="area-list">{{ number_format($activeAreaCount, 0, ',', '.') }} xã, phường đang mở cho hồ sơ thợ.</p>
</section>
<section class="panel profile-panel" aria-label="Danh sách hồ sơ thợ">
    <form method="get" class="filter-bar" action="{{ route('admin.workers.index') }}">
        <label>Tìm kiếm <input name="q" type="search" maxlength="120" value="{{ request('q') }}" placeholder="Tên hiển thị hoặc email"></label>
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả</option>
                @foreach (['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối'] as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="button button-secondary" type="submit">Lọc</button>
    </form>
    <div class="table-scroll">
        <table>
            <thead><tr><th scope="col">Hồ sơ</th><th scope="col">Loại hồ sơ</th><th scope="col">Tài khoản</th><th scope="col">Duyệt hồ sơ</th><th scope="col">Cập nhật</th></tr></thead>
            <tbody>
                @forelse ($profiles as $profile)
                    <tr>
                        <td><a href="{{ route('admin.workers.show', $profile->user_id) }}"><strong>{{ $profile->display_name }}</strong></a><span class="cell-note">{{ $profile->email }}</span></td>
                        <td>{{ $profile->is_team ? 'Đội thợ' : 'Thợ cá nhân' }}</td>
                        <td>{{ $profile->suspended_at ? 'Đã khóa' : ($profile->email_verified_at ? 'Đã kích hoạt' : 'Chờ kích hoạt') }}</td>
                        <td>@include('admin.workers.status')</td>
                        <td class="date-cell"><x-admin.timestamp :value="$profile->updated_at" /></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Không có hồ sơ phù hợp.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['items' => $profiles])
</section>
@endsection
