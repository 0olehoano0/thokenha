@extends('admin.workspace')

@section('title', 'Tổng quan quản trị')

@section('workspace')
@php($statusLabels = \App\Services\AdminRequests::STATUS_LABELS)
    <section id="overview" aria-labelledby="overview-heading">
        <h1 id="overview-heading">Tổng quan quản trị</h1>
        <div class="metrics">
            <a class="metric" href="{{ route('admin.requests.index') }}"><span>Yêu cầu dịch vụ</span><strong>{{ number_format($counts['requests'], 0, ',', '.') }}</strong></a>
            <a class="metric" href="{{ route('admin.workers.index') }}"><span>Hồ sơ chờ duyệt</span><strong>{{ number_format($counts['workers'], 0, ',', '.') }}</strong></a>
            <a class="metric" href="#support"><span>Phiếu hỗ trợ đang mở</span><strong>{{ number_format($counts['tickets'], 0, ',', '.') }}</strong></a>
            <a class="metric" href="{{ route('admin.users.index', ['status' => 'active']) }}"><span>Tài khoản đã kích hoạt</span><strong>{{ number_format($counts['users'], 0, ',', '.') }}</strong></a>
        </div>
    </section>

    <div class="dashboard-grid">
        <section id="requests" class="panel requests-panel" aria-labelledby="requests-heading">
            <h2 id="requests-heading">Yêu cầu dịch vụ</h2>
            <div class="table-scroll">
                <table>
                    <thead><tr><th scope="col">Yêu cầu</th><th scope="col">Khu vực</th><th scope="col">Trạng thái</th><th scope="col">Ngày đăng</th></tr></thead>
                    <tbody>
                        @forelse ($requests as $request)
                            @php($createdAt = \Illuminate\Support\Carbon::parse($request->created_at, 'UTC'))
                            <tr>
                                <td><a href="{{ route('admin.requests.show', $request->id) }}"><strong>{{ $request->title }}</strong></a><span class="cell-note">#{{ $request->id }} · {{ $request->category ?? 'Chưa phân loại' }}</span></td>
                                <td>{{ $request->area }}</td>
                                <td>
                                    <span class="status-pill {{ $request->status === 'cancelled' ? 'status-muted' : '' }}">{{ $statusLabels[$request->status] ?? $request->status }}</span>
                                    @if ($request->moderation_status === 'pending')
                                        @include('admin.requests.moderation', ['job' => $request])
                                    @endif
                                </td>
                                <td class="date-cell"><time datetime="{{ $createdAt->toAtomString() }}">{{ $createdAt->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</time></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty">Chưa có yêu cầu dịch vụ.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($requests->hasPages())
                <nav class="pagination" aria-label="Trang yêu cầu dịch vụ">
                    <span>{{ $requests->currentPage() }} / {{ $requests->lastPage() }}</span>
                    @if ($requests->previousPageUrl())
                        <a href="{{ $requests->previousPageUrl() }}#requests">Trang trước</a>
                    @endif
                    @if ($requests->nextPageUrl())
                        <a href="{{ $requests->nextPageUrl() }}#requests">Trang sau</a>
                    @endif
                </nav>
            @endif
        </section>

        <div class="side-panels">
            <section id="workers" class="panel" aria-labelledby="workers-heading">
                <h2 id="workers-heading">Hồ sơ chờ duyệt</h2>
                @if ($workerQueue->isEmpty())
                    <p class="empty">Chưa có hồ sơ cần duyệt.</p>
                @else
                    <ul class="queue-list">
                        @foreach ($workerQueue as $worker)
                            <li><a href="{{ route('admin.workers.show', $worker->user_id) }}"><strong>{{ $worker->display_name }}</strong></a><span>{{ $worker->is_team ? 'Đội thợ' : 'Thợ cá nhân' }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section id="support" class="panel" aria-labelledby="support-heading">
                <h2 id="support-heading">Phiếu hỗ trợ đang mở</h2>
                @if ($supportQueue->isEmpty())
                    <p class="empty">Chưa có phiếu hỗ trợ đang mở.</p>
                @else
                    <ul class="queue-list">
                        @foreach ($supportQueue as $ticket)
                            <li>
                                <strong>{{ $ticket->kind === 'complaint' ? 'Khiếu nại' : 'Báo hủy' }} #{{ $ticket->id }}</strong>
                                <span>Yêu cầu #{{ $ticket->request_id }} · {{ $ticket->status === 'in_review' ? 'Đang xử lý' : 'Chờ xử lý' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
@endsection
