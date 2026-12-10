@php
    $accountStatus = $account->accountStatus();
    $labels = [
        'active' => 'Đã kích hoạt',
        'pending' => 'Chờ kích hoạt',
        'suspended' => 'Đã khóa',
        'deleted' => 'Đã xóa',
    ];
@endphp
<span class="status-pill {{ $accountStatus !== 'active' ? 'status-muted' : '' }}">{{ $labels[$accountStatus] }}</span>
