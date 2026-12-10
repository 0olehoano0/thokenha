<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AdminAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function __construct(private AdminAccounts $accounts) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'status' => 'nullable|in:active,pending,suspended,deleted']);
        $query = User::query()->select('users.*')->addSelect(['last_login' => DB::table('account_activities')
            ->whereColumn('user_id', 'users.id')->where('action', 'login')->selectRaw('MAX(created_at)')]);
        match ($filters['status'] ?? null) {
            'active' => $query->whereNotNull('email_verified_at')->whereNull('suspended_at'),
            'pending' => $query->whereNull('email_verified_at')->whereNull('suspended_at'),
            'suspended' => $query->whereNotNull('suspended_at'),
            'deleted' => $query->onlyTrashed(),
            default => null,
        };
        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
        }

        return view('admin.users.index', ['users' => $query->latest('id')->paginate(20)->withQueryString()]);
    }

    public function create(): View
    {
        return view('admin.users.form', ['account' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->accounts->create($request->user(), $this->validateUser($request));

        return to_route('admin.users.show', $user->id)->with('status', 'Đã thêm tài khoản.');
    }

    public function show(int $user): View
    {
        $account = User::withTrashed()->findOrFail($user);
        $events = DB::table('account_activities as activity')->leftJoin('users as actors', 'actors.id', '=', 'activity.actor_id')
            ->where('activity.user_id', $user)->select(['activity.*', 'actors.name as actor'])
            ->orderByDesc('activity.id')->paginate(20, pageName: 'activity');
        $liveTokens = $account->tokens()->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        $webUsage = DB::table('sessions')->where('user_id', $user)
            ->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp)->max('last_activity');

        return view('admin.users.show', [
            'account' => $account,
            'hasWorkerProfile' => ! $account->trashed() && DB::table('worker_profiles')->where('user_id', $user)->exists(),
            'events' => $events,
            'lastLogin' => DB::table('account_activities')->where('user_id', $user)->where('action', 'login')->max('created_at'),
            'apiUsage' => $liveTokens->max('last_used_at'),
            'webUsage' => $webUsage,
            'counts' => [
                'requests' => DB::table('service_requests')->where('customer_id', $user)->count(),
                'proposals' => DB::table('proposals')->where('worker_id', $user)->count(),
                'messages' => DB::table('messages')->where('sender_id', $user)->count(),
                'devices' => $liveTokens->count(),
            ],
        ]);
    }

    public function edit(int $user): View
    {
        return view('admin.users.form', ['account' => $this->accounts->editable($user)]);
    }

    public function update(Request $request, int $user): RedirectResponse
    {
        $this->accounts->update($request->user(), $user, $this->validateUser($request, $user));

        return to_route('admin.users.show', $user)->with('status', 'Đã cập nhật tài khoản.');
    }

    public function activate(Request $request, int $user): RedirectResponse
    {
        $this->accounts->activate($request->user(), $user);

        return to_route('admin.users.show', $user)->with('status', 'Đã kích hoạt tài khoản.');
    }

    public function suspension(Request $request, int $user): RedirectResponse
    {
        $suspend = (bool) $request->validate(['suspended' => 'required|boolean'])['suspended'];
        $this->accounts->suspend($request->user(), $user, $suspend);

        return to_route('admin.users.show', $user)->with('status', $suspend ? 'Đã khóa tài khoản.' : 'Đã mở khóa tài khoản.');
    }

    public function destroy(Request $request, int $user): RedirectResponse
    {
        $request->validate(['confirm' => 'accepted']);
        $this->accounts->delete($request->user(), $user);

        return to_route('admin.users.index')->with('status', 'Đã xóa tài khoản và thu hồi quyền truy cập.');
    }

    private function validateUser(Request $request, ?int $user = null): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        $uniqueEmail = Rule::unique('users', 'email');

        return $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email:rfc', 'max:254', $user ? $uniqueEmail->ignore($user) : $uniqueEmail],
            'phone' => 'nullable|string|max:30',
            'password' => ['bail', $user ? 'nullable' : 'required', 'string', 'min:8', 'confirmed', function ($attribute, $value, $fail) {
                if (strlen($value) > 72 || str_contains($value, chr(0))) {
                    $fail('Mật khẩu phải dài tối đa 72 byte và không chứa ký tự null.');
                }
            }],
            'activate' => $user ? 'prohibited' : 'sometimes|boolean',
        ], [
            'name.required' => 'Cần nhập họ tên.',
            'email.required' => 'Cần nhập email.',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email này đã được sử dụng.',
            'password.required' => 'Cần nhập mật khẩu.',
            'password.min' => 'Mật khẩu cần ít nhất 8 ký tự.',
            'password.confirmed' => 'Mật khẩu xác nhận không khớp.',
        ]);
    }
}
