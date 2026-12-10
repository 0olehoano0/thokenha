<span class="status-pill {{ $profile->status === 'approved' ? '' : 'status-muted' }}">
    {{ ['pending' => 'Chờ duyệt', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối'][$profile->status] ?? $profile->status }}
</span>
