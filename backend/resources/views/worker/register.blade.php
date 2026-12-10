@extends('admin.layout')

@section('title', 'Đăng ký làm thợ')

@section('content')
<main class="registration-shell">
    <a class="login-brand brand" href="{{ url('/') }}" aria-label="Thợ Kề Nhà – Trang chủ">
        <span class="brand-mark" aria-hidden="true">TK</span>
        <span class="brand-name">Thợ Kề Nhà</span>
    </a>
    <div class="page-heading">
        <h1>Đăng ký làm thợ</h1>
    </div>

    @if (session('worker_registered'))
        <p class="notice-success" role="status">Đã gửi hồ sơ. Vui lòng xác nhận email để hồ sơ đủ điều kiện được duyệt.</p>
    @elseif (session('worker_application_sent'))
        <p class="notice-success" role="status">Đã gửi hồ sơ thợ. Hồ sơ đang chờ quản trị viên duyệt.</p>
    @else
        <nav class="registration-mode action-row" aria-label="Cách đăng ký">
            <a class="button {{ $existing ? 'button-secondary' : 'button-primary' }}" href="{{ route('workers.register') }}" @if(!$existing) aria-current="page" @endif>Tạo tài khoản mới</a>
            <a class="button {{ $existing ? 'button-primary' : 'button-secondary' }}" href="{{ route('workers.register', ['existing' => 1]) }}" @if($existing) aria-current="page" @endif>Đã có tài khoản</a>
        </nav>
        @if ($areas->isEmpty() || $categories->isEmpty())
            <p class="panel registration-unavailable" role="status">Hiện chưa có khu vực hoặc chuyên môn mở đăng ký.</p>
        @endif
        @if ($errors->any())
            <div class="notice-error workspace-errors" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
        @php($text = fn ($key) => is_string(old($key)) ? old($key) : '')
        <form method="post" class="panel editor" enctype="multipart/form-data" action="{{ route($existing ? 'workers.apply.store' : 'workers.register.store') }}">
            @csrf
            <h2>Tài khoản</h2>
            @if ($existing)
                <div class="form-grid">
                    <label>Email <input type="email" name="email" value="{{ $text('email') }}" autocomplete="username" maxlength="254" required></label>
                    <label>Mật khẩu hiện tại <input type="password" name="password" autocomplete="current-password" maxlength="72" required></label>
                </div>
            @else
                <label>Họ tên người phụ trách <input name="name" value="{{ $text('name') }}" autocomplete="name" maxlength="120" required></label>
                <label>Email <input type="email" name="email" value="{{ $text('email') }}" autocomplete="email" maxlength="254" required></label>
                <div class="form-grid">
                    <label>Mật khẩu <input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                    <label>Xác nhận mật khẩu <input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required></label>
                </div>
            @endif
            <h2>Hồ sơ thợ</h2>
            <div class="form-grid">
                <label>Tên hiển thị <input name="display_name" value="{{ $text('display_name') }}" maxlength="120" required></label>
                <label>Loại hồ sơ
                    <select name="is_team">
                        <option value="0" @selected($text('is_team') !== '1')>Thợ cá nhân</option>
                        <option value="1" @selected($text('is_team') === '1')>Đội thợ</option>
                    </select>
                </label>
            </div>
            <div class="form-grid">
                <fieldset class="choice-list" data-worker-areas>
                    <legend>Khu vực nhận việc</legend>
                    <label>Tỉnh/Thành phố hoạt động
                        <select name="province_code" data-worker-province required>
                            @forelse ($provinces as $province)
                                <option value="{{ $province->code }}" @selected($selectedProvince === $province->code)>{{ $province->name }}</option>
                            @empty
                                <option value="">Chưa nạp danh mục</option>
                            @endforelse
                        </select>
                    </label>
                    <div class="worker-area-rows" data-worker-area-rows>
                        @foreach ($selectedAreas->isEmpty() ? [null] : $selectedAreas as $selectedArea)
                            <div class="worker-area-row" data-worker-area-row>
                                <label>Xã/phường
                                    <select name="area_ids[]" required>
                                        <option value="">Chọn xã/phường</option>
                                        @foreach (['ward' => 'Phường', 'commune' => 'Xã'] as $type => $label)
                                            @if ($provinceAreaGroups->has($type))
                                                <optgroup label="{{ $label }}">
                                                    @foreach ($provinceAreaGroups[$type] as $area)
                                                        <option value="{{ $area->id }}" @selected($selectedArea === $area->id)>{{ $area->name }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endif
                                        @endforeach
                                    </select>
                                </label>
                                <button class="button button-secondary" type="button" data-worker-remove-area hidden>Bỏ</button>
                            </div>
                        @endforeach
                    </div>
                    <button class="button button-secondary worker-area-add" type="button" data-worker-add-area hidden>Thêm xã/phường</button>
                    <p class="subtitle" data-worker-empty-areas @if($provinceAreas->isNotEmpty()) hidden @endif>Tỉnh hoặc thành phố này chưa có xã hoặc phường mở đăng ký.</p>
                    <script type="application/json" data-worker-area-data>@json($areas)</script>
                </fieldset>
                <fieldset class="choice-list">
                    <legend>Chuyên môn</legend>
                    @forelse ($categories as $category)
                        <label class="check-row"><input type="checkbox" name="category_ids[]" value="{{ $category->id }}" @checked(in_array($category->id, (array) old('category_ids', [])))> {{ $category->name }}</label>
                    @empty
                        <p class="subtitle">Chưa có chuyên môn mở.</p>
                    @endforelse
                </fieldset>
            </div>
            <label>Giới thiệu kinh nghiệm <textarea name="bio" rows="4" maxlength="3000">{{ $text('bio') }}</textarea></label>
            <h2>Thông tin xác minh</h2>
            <label>Số điện thoại liên hệ <input type="tel" name="phone" value="{{ $text('phone') }}" autocomplete="tel" maxlength="30" @required(!$existing)></label>
            <label>Địa chỉ thường trú <textarea name="permanent_address" rows="3" maxlength="500">{{ $text('permanent_address') }}</textarea></label>
            <div class="form-grid">
                <label>Ảnh mặt trước CCCD <input type="file" name="id_card_front" accept="image/jpeg,image/png,image/webp" aria-describedby="identity-file-note"></label>
                <label>Ảnh mặt sau CCCD <input type="file" name="id_card_back" accept="image/jpeg,image/png,image/webp" aria-describedby="identity-file-note"></label>
            </div>
            <p id="identity-file-note" class="field-note">Chấp nhận JPG, PNG hoặc WebP, tối đa 8 MB và 16 megapixel mỗi ảnh. Ảnh chỉ hiển thị cho bạn và quản trị viên có quyền duyệt.</p>
            @if ($existing)
                <p class="field-note">Để trống các trường xác minh nếu muốn giữ thông tin đã lưu.</p>
            @endif
            <div class="action-row"><button class="button button-primary" type="submit" data-worker-submit data-has-categories="{{ $categories->isNotEmpty() ? '1' : '0' }}" @disabled($provinceAreas->isEmpty() || $categories->isEmpty())>Gửi hồ sơ</button></div>
        </form>
        <script src="{{ asset('worker-areas.js') }}" defer></script>
    @endif
</main>
@endsection
