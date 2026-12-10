@extends('admin.workspace')

@section('title', 'Hoạt động tài khoản')

@section('workspace')
@php
    $activityLabels = [
        'created' => 'Tạo tài khoản', 'activated' => 'Kích hoạt', 'updated' => 'Cập nhật tài khoản',
        'login' => 'Đăng nhập', 'logout' => 'Đăng xuất', 'suspended' => 'Khóa tài khoản',
        'unsuspended' => 'Mở khóa tài khoản', 'deleted' => 'Xóa tài khoản',
        'worker_submitted' => 'Nộp hồ sơ thợ', 'worker_approved' => 'Duyệt hồ sơ thợ', 'worker_rejected' => 'Từ chối hồ sơ thợ',
    ];
    $sourceLabels = ['web' => 'Trang web', 'api' => 'API ứng dụng', 'admin' => 'Quản trị viên'];
@endphp
<a class="back-link" href="{{ route('admin.users.index') }}">← Tài khoản</a>
<div class="page-heading">
    <div><h1>{{ $account->name }}</h1><p class="subtitle">{{ $account->email }}</p></div>
    <div class="action-row">
        @include('admin.users.status')
        @if ($hasWorkerProfile)
            <a class="button button-secondary" href="{{ route('admin.workers.show', $account) }}">Xem hồ sơ thợ</a>
        @endif
        @unless ($account->is_admin || $account->trashed())
            <a class="button button-secondary" href="{{ route('admin.users.edit', $account) }}">Sửa tài khoản</a>
            @unless ($account->hasVerifiedEmail())
                <form method="post" action="{{ route('admin.users.activate', $account) }}">
                    @csrf @method('PATCH')
                    <button class="button button-primary" type="submit">Kích hoạt</button>
                </form>
            @endunless
            <form method="post" action="{{ route('admin.users.suspension', $account) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="suspended" value="{{ $account->suspended_at ? '0' : '1' }}">
                <button class="button button-secondary" type="submit">{{ $account->suspended_at ? 'Mở khóa' : 'Khóa tài khoản' }}</button>
            </form>
        @endunless
    </div>
</div>

<div class="metrics profile-metrics">
    <div class="metric"><span>Yêu cầu đã đăng</span><strong>{{ $counts['requests'] }}</strong></div>
    <div class="metric"><span>Đề nghị đã gửi</span><strong>{{ $counts['proposals'] }}</strong></div>
    <div class="metric"><span>Tin nhắn đã gửi</span><strong>{{ $counts['messages'] }}</strong></div>
    <div class="metric"><span>Token ứng dụng còn hiệu lực</span><strong>{{ $counts['devices'] }}</strong></div>
</div>

<section class="panel profile-panel" aria-labelledby="details-heading">
    <h2 id="details-heading">Thông tin và truy cập</h2>
    <dl class="details-grid">
        <div><dt>Số điện thoại</dt><dd>{{ $account->phone ?? '—' }}</dd></div>
        <div><dt>Vai trò hiện tại</dt><dd>{{ $account->is_admin ? 'Quản trị viên' : ($account->active_role === 'worker' ? 'Thợ' : 'Khách') }}</dd></div>
        <div><dt>Đăng nhập gần nhất</dt><dd><x-admin.timestamp :value="$lastLogin" /></dd></div>
        <div><dt>Truy cập gần nhất qua phiên web còn hiệu lực</dt><dd><x-admin.timestamp :value="$webUsage ? (int) $webUsage : null" /></dd></div>
        <div><dt>Truy cập gần nhất qua token còn hiệu lực</dt><dd><x-admin.timestamp :value="$apiUsage" /></dd></div>
        <div><dt>Ngày tạo</dt><dd><x-admin.timestamp :value="$account->created_at" /></dd></div>
    </dl>
</section>

<section class="panel profile-panel" aria-labelledby="activity-heading">
    <h2 id="activity-heading">Lịch sử hoạt động</h2>
    <div class="table-scroll">
        <table>
            <thead><tr><th scope="col">Hoạt động</th><th scope="col">Thực hiện qua</th><th scope="col">Thời điểm</th></tr></thead>
            <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td>{{ $activityLabels[$event->action] ?? $event->action }}</td>
                        <td>{{ $event->actor ?? ($sourceLabels[$event->source] ?? $event->source) }}</td>
                        <td class="date-cell"><x-admin.timestamp :value="$event->created_at" /></td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="empty">Chưa ghi nhận hoạt động.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['items' => $events])
</section>

@unless ($account->is_admin || $account->trashed())
    <details class="delete-panel">
        <summary>Xóa tài khoản</summary>
        <form method="post" action="{{ route('admin.users.destroy', $account) }}">
            @csrf @method('DELETE')
            <p>Thao tác này thu hồi quyền truy cập và lưu lịch sử để đối chiếu.</p>
            <label class="check-row"><input type="checkbox" name="confirm" value="1" required> Tôi xác nhận xóa tài khoản này</label>
            <button type="submit" class="button button-danger">Xóa tài khoản</button>
        </form>
    </details>
@endunless
@endsection
