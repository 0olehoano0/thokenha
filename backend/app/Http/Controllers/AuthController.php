<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountActivity;
use App\Services\AccountRegistration;
use App\Services\UserAvatars;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(private UserAvatars $avatars) {}

    public function register(Request $request, AccountRegistration $registration): JsonResponse
    {
        $this->normalizeEmail($request);
        $registration->register($request->validate([
            ...$registration->rules($this->newPasswordRules()),
            ...UserAvatars::RULES,
        ]));

        return response()->json(['message' => 'Vui lòng kích hoạt tài khoản qua email.'], 201);
    }

    public function verify(string $id, string $hash): JsonResponse
    {
        DB::transaction(function () use ($id, $hash) {
            $user = User::lockForUpdate()->findOrFail($id);
            abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

            if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
                AccountActivity::record($user, 'activated', 'api');
                event(new Verified($user));
            }
        }, attempts: 3);

        return response()->json(['message' => 'Tài khoản đã được kích hoạt.']);
    }

    public function resend(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $email = $request->validate(['email' => 'required|email:rfc|max:254'])['email'];
        $user = User::where('email', $email)->first();

        if ($user && ! $user->hasVerifiedEmail() && ! $user->suspended_at) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json(['message' => 'Nếu tài khoản cần kích hoạt, hệ thống sẽ gửi email.']);
    }

    public function login(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => 'required|email:rfc|max:254',
            'password' => $this->passwordRules(),
            'device_name' => 'required|string|max:120',
        ]);

        return DB::transaction(function () use ($data) {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            if (! $user || ! Hash::check($data['password'], $user->password)) {
                throw ValidationException::withMessages(['email' => 'Thông tin đăng nhập không hợp lệ.']);
            }

            abort_unless($user->hasVerifiedEmail(), 403, 'Vui lòng kích hoạt tài khoản.');
            abort_if($user->suspended_at, 403, 'Tài khoản đang bị khóa.');

            $token = $user->createToken($data['device_name'], expiresAt: now()->addDays(30))->plainTextToken;
            AccountActivity::record($user, 'login', 'api');

            return response()->json([
                'token' => $token,
                'token_type' => 'Bearer',
                'user' => $this->avatars->account($user),
            ]);
        }, attempts: 3);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        DB::transaction(function () use ($user) {
            $user->currentAccessToken()->delete();
            AccountActivity::record($user, 'logout', 'api');
        });

        return response()->json(status: 204);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->avatars->account($request->user()));
    }

    public function avatar(Request $request): Response
    {
        return $this->avatars->show($request->user(), inline: $request->query('format') === 'inline');
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'phone' => 'sometimes|nullable|string|max:30',
            'active_role' => ['sometimes', Rule::in(['customer', 'worker'])],
            ...UserAvatars::RULES,
        ]);
        $avatar = $this->avatars->prepare($data);

        return DB::transaction(function () use ($request, $data, $avatar) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if (($data['active_role'] ?? null) === 'worker') {
                abort_unless(DB::table('worker_profiles')->where('user_id', $user->id)->where('status', 'approved')->exists(), 422, 'Hồ sơ thợ cần được duyệt trước khi chuyển vai trò.');
            }

            $user->fill(array_intersect_key($data, array_flip(['name', 'phone'])));
            if (isset($data['active_role'])) {
                $user->active_role = $data['active_role'];
            }
            $user->save();
            if ($avatar !== null) {
                $this->avatars->save($user, $avatar);
            }
            if ($avatar !== null || $user->wasChanged(['name', 'phone', 'active_role'])) {
                AccountActivity::record($user, 'updated', 'api');
            }

            return response()->json($this->avatars->account($user->refresh()));
        }, attempts: 3);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => 'required|email:rfc|max:254']);
        Password::sendResetLink($data);

        return response()->json(['message' => 'Nếu tài khoản tồn tại, hệ thống sẽ gửi hướng dẫn đặt lại mật khẩu.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => 'required|email:rfc|max:254',
            'token' => 'required|string|max:120',
            'password' => $this->newPasswordRules(),
        ]);

        $status = DB::transaction(function () use ($data) {
            User::where('email', $data['email'])->lockForUpdate()->first();

            return Password::reset($data, function (User $user, string $password) {
                $user->forceFill(['password' => Hash::make($password), 'remember_token' => null])->save();
                $user->tokens()->delete();
            });
        });

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['token' => 'Mã đặt lại không hợp lệ hoặc đã hết hạn.']);
        }

        return response()->json(['message' => 'Đã đặt lại mật khẩu. Vui lòng đăng nhập lại.']);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => $this->passwordRules(),
            'password' => [...$this->newPasswordRules(), 'different:current_password'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại không đúng.']);
            }
            $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => null])->save();
            Password::deleteToken($user);
            $user->tokens()->delete();
        });

        return response()->json(['message' => 'Đã đổi mật khẩu. Vui lòng đăng nhập lại.']);
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
    }

    private function newPasswordRules(): array
    {
        return [...$this->passwordRules(), 'min:8', 'confirmed'];
    }

    private function passwordRules(): array
    {
        return ['bail', 'required', 'string', function ($attribute, $value, $fail) {
            if (strlen($value) > 72 || str_contains($value, chr(0))) {
                $fail('Mật khẩu phải dài tối đa 72 byte và không chứa ký tự null.');
            }
        }];
    }
}
