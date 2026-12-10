@extends('admin.workspace')

@section('title', 'Tin đăng của khách')

@section('workspace')
<div class="page-heading"><h1>Tin đăng của khách</h1></div>
<section class="panel" aria-label="Danh sách tin đăng">
    <form class="filter-bar" method="get" action="{{ route('admin.requests.index') }}">
        <label>Tìm kiếm <input type="search" name="q" value="{{ request('q') }}" maxlength="120" placeholder="Mã tin, tiêu đề, tên, email hoặc số điện thoại"></label>
        <label>Trạng thái duyệt
            <select name="moderation">
                <option value="">Tất cả tin hiện tại</option>
                @foreach (['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'deleted' => 'Đã xóa'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('moderation') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Trạng thái xử lý
            <select name="status">
                <option value="">Tất cả</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Khu vực
            <select name="area_id">
                <option value="">Tất cả</option>
                @foreach ($areas as $area)
                    <option value="{{ $area->id }}" @selected((int) request('area_id') === $area->id)>{{ $area->name }}{{ $area->province ? ' · '.$area->province : '' }}</option>
                @endforeach
            </select>
        </label>
        <label>Người phụ trách
            <select name="coordinator_id">
                <option value="">Tất cả</option>
                @foreach ($coordinators as $coordinator)
                    <option value="{{ $coordinator->id }}" @selected((int) request('coordinator_id') === $coordinator->id)>{{ $coordinator->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="check-row request-filter-checkbox"><input type="checkbox" name="unanswered" value="1" @checked(request()->boolean('unanswered'))> Chưa có phản hồi</label>
        <button class="button button-secondary" type="submit">Lọc</button>
    </form>
    <div class="table-scroll">
        <table>
            <thead><tr><th scope="col">Tin đăng</th><th scope="col">Khách đăng</th><th scope="col">Khu vực</th><th scope="col">Duyệt tin</th><th scope="col">Xử lý</th><th scope="col">Phụ trách</th><th scope="col">Ngày đăng</th><th scope="col">Thao tác</th></tr></thead>
            <tbody>
                @forelse ($jobs as $job)
                    <tr>
                        <td><strong>{{ $job->title }}</strong><span class="cell-note">#{{ $job->id }} · {{ $job->category ?? 'Chưa phân loại' }}</span></td>
                        <td>{{ $job->customer_name }}</td>
                        <td>{{ $job->area }}</td>
                        <td>@include('admin.requests.moderation')</td>
                        <td><span class="status-pill {{ $job->status === 'cancelled' ? 'status-muted' : '' }}">{{ $statuses[$job->status] ?? $job->status }}</span></td>
                        <td>{{ $job->coordinator_name ?? 'Chưa gán' }}</td>
                        <td class="date-cell"><x-admin.timestamp :value="$job->created_at" /></td>
                        <td><a href="{{ route('admin.requests.show', $job->id) }}">Xem chi tiết</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">Không có tin đăng phù hợp.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['items' => $jobs])
</section>
@endsection
