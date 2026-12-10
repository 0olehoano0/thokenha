<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountRegistration;
use App\Services\WorkerProfiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WorkerRegistrationController extends Controller
{
    private const DEFAULT_PROVINCE_CODE = '38';

    public function create(Request $request): View
    {
        $provinces = DB::table('provinces')->orderBy('name')->get();
        $areas = DB::table('areas')->where('active', true)->whereNotNull('ward_code')->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'province_code', 'unit_type'])->groupBy('province_code');
        $previousProvince = $request->old('province_code');
        $selectedProvince = is_string($previousProvince) && $provinces->contains('code', $previousProvince)
            ? $previousProvince
            : self::DEFAULT_PROVINCE_CODE;
        $provinceAreas = $areas->get($selectedProvince, collect());
        $previousAreas = $request->old('area_ids', []);
        $selectedAreas = $provinceAreas->pluck('id')->filter(
            fn (int $area) => is_array($previousAreas) && in_array($area, $previousAreas),
        )->take(30);

        return view('worker.register', [
            'provinces' => $provinces,
            'areas' => $areas,
            'provinceAreas' => $provinceAreas,
            'provinceAreaGroups' => $provinceAreas->groupBy('unit_type'),
            'selectedProvince' => $selectedProvince,
            'selectedAreas' => $selectedAreas,
            'categories' => DB::table('categories')->where('active', true)->orderBy('name')->get(['id', 'name']),
            'existing' => $request->boolean('existing'),
        ]);
    }

    public function store(Request $request, AccountRegistration $registration, WorkerProfiles $profiles): RedirectResponse
    {
        $this->normalizeEmail($request);
        $rules = $registration->rules([...$this->passwordRules(), 'min:8', 'confirmed']);
        $rules['phone'] = 'required|string|max:30';
        $data = $request->validate($rules + $this->profileRules($request, $profiles), $this->messages() + [
            'name.required' => 'Cần nhập họ tên người phụ trách.',
            'email.unique' => 'Email đã được đăng ký. Chọn “Đã có tài khoản” để gửi hồ sơ.',
            'phone.required' => 'Cần nhập số điện thoại.',
            'password.min' => 'Mật khẩu cần ít nhất 8 ký tự.',
            'password.confirmed' => 'Mật khẩu xác nhận không khớp.',
        ]);

        $registration->register($data, worker: $data);

        return to_route('workers.register')->with('worker_registered', true);
    }

    public function apply(Request $request, WorkerProfiles $profiles): RedirectResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => 'required|email:rfc|max:254',
            'password' => $this->passwordRules(),
        ] + $this->profileRules($request, $profiles), $this->messages());

        DB::transaction(function () use ($data, $profiles) {
            $user = User::where('email', $data['email'])->lockForUpdate()->first();
            if (! $user || ! Hash::check($data['password'], $user->password)
                || ! $user->hasVerifiedEmail() || $user->suspended_at || $user->is_admin) {
                throw ValidationException::withMessages(['email' => 'Kiểm tra email, mật khẩu và trạng thái kích hoạt tài khoản.']);
            }
            $user->active_role = 'worker';
            $user->save();
            $profiles->save($user->id, $data, 'web');
        }, attempts: 3);

        return to_route('workers.register', ['existing' => 1])->with('worker_application_sent', true);
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
    }

    private function profileRules(Request $request, WorkerProfiles $profiles): array
    {
        $province = $request->input('province_code');

        return [
            'province_code' => ['required', 'string', 'size:2', Rule::exists('provinces', 'code')],
        ] + $profiles->rules(is_string($province) && strlen($province) === 2 ? $province : '');
    }

    private function passwordRules(): array
    {
        return ['bail', 'required', 'string', function ($attribute, $value, $fail) {
            if (strlen($value) > 72 || str_contains($value, chr(0))) {
                $fail('Mật khẩu phải dài tối đa 72 byte và không chứa ký tự null.');
            }
        }];
    }

    private function messages(): array
    {
        return [
            'email.required' => 'Cần nhập email.',
            'email.email' => 'Email không hợp lệ.',
            'display_name.required' => 'Cần nhập tên hiển thị.',
            'province_code.required' => 'Chọn tỉnh hoặc thành phố hoạt động.',
            'province_code.exists' => 'Tỉnh hoặc thành phố này không có trong danh mục.',
            'area_ids.required' => 'Chọn ít nhất một xã hoặc phường nhận việc.',
            'category_ids.required' => 'Chọn ít nhất một chuyên môn đang mở.',
            'area_ids.*.exists' => 'Chọn xã hoặc phường đang mở thuộc tỉnh hoặc thành phố đã chọn.',
            'category_ids.*.exists' => 'Một chuyên môn đã chọn hiện không mở đăng ký.',
            'password.required' => 'Cần nhập mật khẩu.',
            'permanent_address.max' => 'Địa chỉ thường trú tối đa 500 ký tự.',
            'id_card_front.mimetypes' => 'Ảnh mặt trước CCCD phải là JPG, PNG hoặc WebP.',
            'id_card_back.mimetypes' => 'Ảnh mặt sau CCCD phải là JPG, PNG hoặc WebP.',
            'id_card_front.max' => 'Ảnh mặt trước CCCD tối đa 8 MB.',
            'id_card_back.max' => 'Ảnh mặt sau CCCD tối đa 8 MB.',
        ];
    }
}
