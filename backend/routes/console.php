<?php

use App\Models\User;
use App\Services\RequestExpiry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('requests:expire', function (RequestExpiry $expiry) {
    $this->info('Tin đã hết hạn: '.$expiry->sweep());
})->purpose('Đóng các tin tìm thợ đã quá hạn 5 ngày');

Schedule::command('requests:expire')->everyMinute()->withoutOverlapping();

Artisan::command('account:create-admin {email}', function () {
    $email = strtolower(trim($this->argument('email')));
    $emailValidator = Validator::make(['email' => $email], ['email' => 'required|email:rfc|max:254|unique:users']);
    if ($emailValidator->fails()) {
        $this->error('Email không hợp lệ hoặc đã có tài khoản. Với tài khoản đã kích hoạt, dùng account:admin.');

        return 1;
    }

    $data = [
        'email' => $email,
        'name' => trim((string) $this->ask('Tên quản trị viên')),
        'password' => $this->secret('Mật khẩu', false),
        'password_confirmation' => $this->secret('Nhập lại mật khẩu', false),
    ];
    $validator = Validator::make($data, [
        'name' => 'required|string|max:120',
        'password' => ['bail', 'required', 'string', 'min:8', 'confirmed', function ($attribute, $password, $fail) {
            if (strlen($password) > 72 || str_contains($password, chr(0))) {
                $fail('Mật khẩu phải dài tối đa 72 byte và không chứa ký tự null.');
            }
        }],
    ]);
    if ($validator->fails()) {
        $this->error('Cần tên hợp lệ và mật khẩu khớp với phần xác nhận, dài ít nhất 8 ký tự và tối đa 72 byte.');

        return 1;
    }

    $administrator = new User(['email' => $email, 'name' => $data['name'], 'password' => Hash::make($data['password'])]);
    try {
        $administrator->forceFill(['is_admin' => true, 'email_verified_at' => now()])->save();
    } catch (UniqueConstraintViolationException) {
        $this->error('Tài khoản đã tồn tại. Dùng account:admin nếu tài khoản đã kích hoạt.');

        return 1;
    }

    $this->info('Đã tạo tài khoản quản trị. Đăng nhập tại '.route('login'));

    return 0;
})->purpose('Tạo tài khoản quản trị mới với mật khẩu nhập ẩn');

Artisan::command('account:admin {email} {--remove}', function () {
    $email = strtolower(trim($this->argument('email')));
    $grant = ! $this->option('remove');

    $updated = DB::transaction(function () use ($email, $grant) {
        $user = User::where('email', $email)->lockForUpdate()->first();
        if (! $user || ($grant && (! $user->hasVerifiedEmail() || $user->suspended_at))) {
            return false;
        }

        $user->forceFill(['is_admin' => $grant])->save();
        $user->tokens()->delete();

        return true;
    });

    if (! $updated) {
        $this->error('Tài khoản không tồn tại hoặc chưa đủ điều kiện làm quản trị viên.');

        return 1;
    }

    $this->info('Đã cập nhật quyền quản trị. Tài khoản cần đăng nhập lại.');

    return 0;
})->purpose('Cấp hoặc thu hồi quyền quản trị trên tài khoản đã có');
