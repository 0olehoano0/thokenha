@extends('admin.workspace')

@section('title', 'Tài khoản')

@section('workspace')
<div class="page-heading">
    <h1>Tài khoản</h1>
    <a class="button button-primary" href="{{ route('admin.users.create') }}">Thêm tài khoản</a>
</div>

<section class="panel" aria-label="Danh sách tài khoản">
    <form method="get" class="filter-bar" action="{{ route('admin.users.index') }}">
        <label>Tìm kiếm <input name="q" type="search" maxlength="120" value="{{ request('q') }}" placeholder="Tên, email hoặc số điện thoại"></label>
        <label>Trạng thái
            <select name="status">
                <option value="">Tất cả tài khoản hiện tại</option>
                @foreach (['active' => 'Đã kích hoạt', 'pending' => 'Chờ kích hoạt', 'suspended' => 'Đã khóa', 'deleted' => 'Đã xóa'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="button button-secondary" type="submit">Lọc</button>
    </form>
    <div class="table-scroll">
        <table>
            <thead><tr><th scope="col">Tài khoản</th><th scope="col">Vai trò</th><th scope="col">Trạng thái</th><th scope="col">Đăng nhập gần nhất</th><th scope="col">Thao tác</th></tr></thead>
            <tbody>
                @forelse ($users as $account)
                    <tr>
                        <td><a href="{{ route('admin.users.show', $account) }}"><strong>{{ $account->name }}</strong></a><span class="cell-note">{{ $account->email }}</span></td>
                        <td>{{ $account->is_admin ? 'Quản trị viên' : ($account->active_role === 'worker' ? 'Thợ' : 'Khách') }}</td>
                        <td>@include('admin.users.status')</td>
                        <td class="date-cell"><x-admin.timestamp :value="$account->last_login" /></td>
                        <td><a href="{{ route('admin.users.show', $account) }}">Xem hoạt động</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Không tìm thấy tài khoản phù hợp.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['items' => $users])
</section>
@endsection
