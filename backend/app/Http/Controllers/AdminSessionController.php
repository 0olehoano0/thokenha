<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminSessionController extends Controller
{
    public function create(): View
    {
        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        $credentials = $request->validate([
            'email' => 'required|email:rfc|max:254',
            'password' => 'required|string|max:72',
        ], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Địa chỉ email không hợp lệ.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        $password = $credentials['password'];
        if (strlen($password) > 72 || str_contains($password, chr(0))
            || ! Auth::guard('web')->attemptWhen(
                $credentials,
                fn (User $user) => $user->is_admin && $user->hasVerifiedEmail() && ! $user->suspended_at,
            )) {
            throw ValidationException::withMessages(['email' => 'Thông tin đăng nhập không hợp lệ hoặc tài khoản không có quyền quản trị.']);
        }

        $request->session()->regenerate();
        AccountActivity::record(Auth::guard('web')->user(), 'login', 'web');

        return to_route('admin.dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        AccountActivity::record($request->user(), 'logout', 'web');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
