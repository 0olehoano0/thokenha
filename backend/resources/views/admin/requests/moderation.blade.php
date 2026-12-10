@if ($job->deleted_at)
    <span class="status-pill status-muted">Đã xóa</span>
@elseif ($job->moderation_status === 'pending')
    <span class="status-pill status-muted">Chờ duyệt</span>
@else
    <span class="status-pill">Đã duyệt</span>
@endif
