@props(['value'])

@if ($value)
    @php($time = is_int($value) ? \Illuminate\Support\Carbon::createFromTimestampUTC($value) : \Illuminate\Support\Carbon::parse($value, 'UTC'))
    <time datetime="{{ $time->toAtomString() }}">{{ $time->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') }}</time>
@else
    <span class="cell-note">Chưa ghi nhận</span>
@endif
