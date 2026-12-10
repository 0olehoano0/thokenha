@extends('admin.workspace')

@section('title', 'Tin đăng #'.$job->id)

@section('workspace')
@php
    $offerKinds = ['repair' => 'Sửa hoặc lắp đặt', 'survey' => 'Khảo sát', 'quote' => 'Báo giá cải tạo'];
    $offerStatuses = ['pending' => 'Chờ chọn', 'selected' => 'Đã chọn'];
    $appointmentStatuses = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'];
    $eventLabels = [
        'created' => 'Đăng tin', 'updated' => 'Sửa tin', 'photo_removed' => 'Xóa ảnh',
        'classified' => 'Phân loại', 'coordinator_assigned' => 'Cập nhật người phụ trách',
        'proposal_received' => 'Nhận đề nghị', 'proposal_updated' => 'Cập nhật đề nghị', 'proposal_selected' => 'Chọn đề nghị',
        'appointment_confirmed' => 'Xác nhận lịch', 'survey_completed' => 'Hoàn thành khảo sát',
        'start' => 'Bắt đầu làm', 'finish' => 'Báo làm xong', 'complete' => 'Xác nhận hoàn thành',
        'cancelled' => 'Hủy tin', 'reopened' => 'Đăng lại', 'cost_change_proposed' => 'Đề nghị chi phí phát sinh',
        'approved' => 'Duyệt tin', 'deleted' => 'Xóa tin',
        'cost_change_approved' => 'Duyệt chi phí phát sinh', 'cost_change_rejected' => 'Từ chối chi phí phát sinh',
    ];
    $reason = old('reason');
    $deleteReason = old('delete_reason');
@endphp
<a class="back-link" href="{{ route('admin.requests.index') }}">← Tin đăng của khách</a>
<div class="page-heading">
    <div><h1>{{ $job->title }}</h1><p class="subtitle">Tin #{{ $job->id }} · {{ $job->category ?? 'Chưa phân loại' }}</p></div>
    <div class="action-row">
        @include('admin.requests.moderation')
        <span class="status-pill {{ $job->status === 'cancelled' ? 'status-muted' : '' }}">{{ $statuses[$job->status] ?? $job->status }}</span>
    </div>
</div>
<div class="dashboard-grid">
    <section class="panel" aria-labelledby="request-info">
        <h2 id="request-info">Thông tin tin đăng</h2>
        <dl class="details-grid">
            <div><dt>Tên người đăng</dt><dd><a href="{{ route('admin.users.show', $job->customer_id) }}">{{ $job->customer_name }}</a><span class="cell-note">{{ $job->customer_email }}</span></dd></div>
            <div><dt>Số điện thoại liên hệ</dt><dd>{{ $job->contact_phone ?? $job->account_phone ?? 'Chưa cung cấp' }}</dd></div>
            <div><dt>Khu vực</dt><dd>{{ $job->area }}</dd></div>
            <div><dt>Địa chỉ</dt><dd>{{ $job->address }}</dd></div>
            <div><dt>Ngày đăng</dt><dd><x-admin.timestamp :value="$job->created_at" /></dd></div>
            @if ($job->preferred_from && $job->preferred_to)
                <div class="detail-wide"><dt>Khung giờ mong muốn</dt><dd><x-admin.timestamp :value="$job->preferred_from" /> đến <x-admin.timestamp :value="$job->preferred_to" /></dd></div>
            @endif
            @if ($job->square_meters !== null || $job->budget !== null || $job->desired_start !== null)
                @if ($job->square_meters !== null)<div><dt>Diện tích</dt><dd>{{ $job->square_meters }} m²</dd></div>@endif
                @if ($job->budget !== null)<div><dt>Ngân sách</dt><dd>{{ number_format($job->budget, 0, ',', '.') }} đ</dd></div>@endif
                @if ($job->desired_start !== null)<div><dt>Ngày muốn bắt đầu</dt><dd>{{ \Illuminate\Support\Carbon::parse($job->desired_start)->format('d/m/Y') }}</dd></div>@endif
            @endif
            <div class="detail-wide"><dt>Tình trạng cần sửa chữa hoặc nội dung yêu cầu</dt><dd class="preserve-lines">{{ $job->description }}</dd></div>
        </dl>
        @if ($photos->isNotEmpty())
            <div class="request-photos">
                @foreach ($photos as $photo)
                    <a href="{{ route('admin.requests.photo', [$job->id, $photo]) }}">
                        <img loading="lazy" src="{{ route('admin.requests.photo', [$job->id, $photo]) }}" alt="Ảnh đính kèm {{ $loop->iteration }}">
                    </a>
                @endforeach
            </div>
        @endif
    </section>
    <div class="side-panels request-actions">
        @if ($job->deleted_at)
            <section class="panel editor" aria-label="Trạng thái tin đăng">
                <h2>Tin đã xóa</h2>
                <p class="subtitle">Thời điểm xóa <x-admin.timestamp :value="$job->deleted_at" /></p>
            </section>
        @else
        @if ($job->status === 'awaiting_classification')
            <form class="panel editor" method="post" action="{{ route('admin.requests.classify', $job->id) }}">
                @csrf @method('PATCH')
                <h2>Phân loại tin đăng</h2>
                @if ($categories->isNotEmpty())
                    <label>Danh mục
                        <select name="category_id" required>
                            <option value="">Chọn danh mục</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="action-row"><button type="submit" class="button button-primary">Phân loại</button></div>
                @else
                    <p class="subtitle">Hiện chưa có danh mục đang mở.</p>
                @endif
            </form>
        @endif
        @if ($job->moderation_status === 'pending' && in_array($job->status, ['awaiting_classification', 'awaiting_offer', 'awaiting_survey'], true))
            <form class="panel editor" method="post" action="{{ route('admin.requests.approve', $job->id) }}">
                @csrf @method('PATCH')
                <h2>Duyệt tin đăng</h2>
                @if ($job->status === 'awaiting_classification')
                    <p class="subtitle">Chọn danh mục trước khi duyệt.</p>
                @endif
                <div class="action-row"><button type="submit" class="button button-primary" @disabled($job->status === 'awaiting_classification')>Duyệt tin đăng</button></div>
            </form>
        @endif
        <form class="panel editor" method="post" action="{{ route('admin.requests.assign', $job->id) }}">
            @csrf @method('PATCH')
            <h2>Điều phối</h2>
            <label>Người phụ trách
                <select name="coordinator_id">
                    <option value="">Chưa gán</option>
                    @foreach ($coordinators as $coordinator)
                        <option value="{{ $coordinator->id }}" @selected((string) old('coordinator_id', $job->coordinator_id) === (string) $coordinator->id)>{{ $coordinator->name }}</option>
                    @endforeach
                </select>
            </label>
            <div class="action-row"><button type="submit" class="button button-secondary">Lưu người phụ trách</button></div>
        </form>
        @unless(in_array($job->status, ['completed', 'cancelled', 'expired'], true))
            <details class="delete-panel request-cancel" @if($errors->has('reason')) open @endif>
                <summary>Hủy tin đăng</summary>
                <form method="post" action="{{ route('admin.requests.cancel', $job->id) }}">
                    @csrf
                    <label>Lý do hủy <textarea name="reason" maxlength="2000" rows="3" required>{{ is_string($reason) ? $reason : '' }}</textarea></label>
                    <button type="submit" class="button button-danger">Xác nhận hủy</button>
                </form>
            </details>
        @endunless
        <details class="delete-panel request-cancel" @if($errors->has('confirm') || $errors->has('delete_reason')) open @endif>
            <summary>Xóa tin đăng</summary>
            <form method="post" action="{{ route('admin.requests.destroy', $job->id) }}">
                @csrf @method('DELETE')
                <p>Xóa tin khỏi ứng dụng và hủy lịch đang hiệu lực. Lịch sử vẫn xem được trong quản trị.</p>
                <label>Lý do xóa (tùy chọn) <textarea name="delete_reason" rows="3" maxlength="2000">{{ is_string($deleteReason) ? $deleteReason : '' }}</textarea></label>
                <label class="check-row"><input type="checkbox" name="confirm" value="1" required> Tôi xác nhận xóa tin này</label>
                <button type="submit" class="button button-danger">Xác nhận xóa</button>
            </form>
        </details>
        @endif
    </div>
</div>
<section class="panel profile-panel" aria-labelledby="request-offers">
    <h2 id="request-offers">Đề nghị và báo giá</h2>
    <div class="table-scroll">
        <table>
            <thead><tr><th scope="col">Thợ</th><th scope="col">Đề nghị</th><th scope="col">Giá ước tính</th><th scope="col">Giờ hẹn dự kiến</th><th scope="col">Trạng thái</th></tr></thead>
            <tbody>
                @forelse ($offers as $offer)
                    <tr>
                        <td>{{ $offer->display_name ?? 'Thợ #'.$offer->worker_id }}</td>
                        <td>
                            {{ $offerKinds[$offer->kind] ?? $offer->kind }} <span class="cell-note">Lượt đăng {{ $offer->round }}</span>
                            @if ($offer->items || $offer->note || $offer->duration_days || $offer->warranty)
                                <details>
                                    <summary>Chi tiết</summary>
                                    @if ($offer->items)
                                        <ul>
                                            @foreach ($offer->items as $item)
                                                <li>{{ $item['description'] }} · {{ number_format($item['amount'], 0, ',', '.') }} đ</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($offer->duration_days)<p>Thời gian {{ $offer->duration_days }} ngày</p>@endif
                                    @if ($offer->warranty)<p>Bảo hành {{ $offer->warranty }}</p>@endif
                                    @if ($offer->note)<p class="preserve-lines">{{ $offer->note }}</p>@endif
                                </details>
                            @endif
                        </td>
                        <td>
                            {{ $offer->estimated_price !== null ? number_format($offer->estimated_price, 0, ',', '.').' đ' : '—' }}
                            @if ($offer->survey_fee !== null)<span class="cell-note">Phí khảo sát {{ number_format($offer->survey_fee, 0, ',', '.') }} đ</span>@endif
                        </td>
                        <td class="date-cell"><x-admin.timestamp :value="$offer->scheduled_at" /></td>
                        <td>{{ $offerStatuses[$offer->status] ?? $offer->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">Chưa có đề nghị hoặc báo giá.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['items' => $offers])
</section>
<section class="panel profile-panel" aria-labelledby="request-appointments">
    <h2 id="request-appointments">Lịch hẹn</h2>
    <div class="table-scroll">
        <table>
            <thead><tr><th scope="col">Thợ</th><th scope="col">Loại lịch</th><th scope="col">Giờ hẹn</th><th scope="col">Trạng thái</th></tr></thead>
            <tbody>
                @forelse ($appointments as $appointment)
                    <tr>
                        <td>{{ $appointment->display_name ?? 'Thợ #'.$appointment->worker_id }}</td>
                        <td>{{ $offerKinds[$appointment->kind] ?? $appointment->kind }}</td>
                        <td class="date-cell"><x-admin.timestamp :value="$appointment->scheduled_at" /></td>
                        <td>{{ $appointmentStatuses[$appointment->status] ?? $appointment->status }}@if($appointment->cancel_reason)<span class="cell-note">{{ $appointment->cancel_reason }}</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">Chưa có lịch hẹn.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['items' => $appointments])
</section>
<section class="panel profile-panel" aria-labelledby="request-events">
    <h2 id="request-events">Lịch sử xử lý</h2>
    <div class="table-scroll">
        <table>
            <thead><tr><th scope="col">Thao tác</th><th scope="col">Người thực hiện</th><th scope="col">Trạng thái sau thao tác</th><th scope="col">Thời điểm</th></tr></thead>
            <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td>{{ $eventLabels[$event->type] ?? $event->type }}@if(!empty($event->details['reason']))<span class="cell-note preserve-lines">{{ $event->details['reason'] }}</span>@endif</td>
                        <td>{{ $event->actor }}</td>
                        <td>{{ $statuses[$event->to_status] ?? $event->to_status }}</td>
                        <td class="date-cell"><x-admin.timestamp :value="$event->created_at" /></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="empty">Chưa có lịch sử xử lý.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @include('admin.partials.pagination', ['items' => $events])
</section>
@endsection
