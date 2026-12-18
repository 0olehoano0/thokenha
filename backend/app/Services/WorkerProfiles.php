<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class WorkerProfiles
{
    public function __construct(private WorkerIdentity $identity) {}

    public function rules(?string $provinceCode = null): array
    {
        $area = Rule::exists('areas', 'id')->where('active', true);
        if ($provinceCode !== null) {
            $area->where('province_code', $provinceCode)->whereNotNull('ward_code');
        }

        return [
            'display_name' => 'required|string|max:120',
            'bio' => 'nullable|string|max:3000',
            'is_team' => 'required|boolean',
            'area_ids' => 'required|array|list|min:1|max:30',
            'area_ids.*' => ['integer', 'distinct', $area],
            'category_ids' => 'required|array|list|min:1|max:40',
            'category_ids.*' => ['integer', 'distinct', Rule::exists('categories', 'id')->where('active', true)],
        ] + $this->identity->rules();
    }

    public function apply(int $id, array $input): object
    {
        $province = Validator::make($input, [
            'province_code' => ['required', 'string', Rule::exists('provinces', 'code')],
        ], ['province_code.*' => 'Vui lòng chọn tỉnh hoặc thành phố hoạt động.'])->validate()['province_code'];

        return DB::transaction(function () use ($id, $input, $province) {
            User::lockForUpdate()->findOrFail($id);
            $status = DB::table('worker_profiles')->where('user_id', $id)->value('status');
            abort_if($status !== null && $status !== 'rejected', 409, 'Tài khoản đã có hồ sơ thợ. Vui lòng tải lại trạng thái.');
            $existing = $this->identity->metadata($id);
            $rules = $this->rules($province);
            foreach (['front', 'back'] as $side) {
                $field = 'id_card_'.$side;
                if (! $existing['has_'.$field]) {
                    $rules[$field] = str_replace('sometimes|nullable', 'required', $rules[$field]);
                }
            }
            $data = Validator::make($input, array_replace($rules, [
                'phone' => 'required|string|max:30',
                'current_address' => 'required|string|max:500',
                'experience_years' => 'required|integer|min:0|max:80',
            ]), [
                'area_ids.*' => 'Vui lòng chọn phường hoặc xã thuộc tỉnh hoạt động.',
                'area_ids.*.exists' => 'Phường hoặc xã phải thuộc tỉnh hoạt động.',
                'category_ids.*' => 'Vui lòng chọn chuyên môn đang hoạt động.',
                'phone.required' => 'Vui lòng nhập số điện thoại.',
                'current_address.required' => 'Vui lòng nhập địa chỉ hiện tại.',
                'experience_years.*' => 'Số năm kinh nghiệm phải là số nguyên từ 0 đến 80.',
                'id_card_front.required' => 'Vui lòng thêm ảnh mặt trước CCCD.',
                'id_card_back.required' => 'Vui lòng thêm ảnh mặt sau CCCD.',
            ])->validate();

            return $this->save($id, $data);
        }, attempts: 3);
    }

    public function save(int $id, array $data, string $source = 'api'): object
    {
        return DB::transaction(function () use ($id, $data, $source) {
            $user = User::lockForUpdate()->findOrFail($id);
            $profile = DB::table('worker_profiles')->where('user_id', $id)->lockForUpdate()->first();
            $values = [
                'display_name' => $data['display_name'], 'bio' => $data['bio'] ?? null, 'is_team' => $data['is_team'],
                'status' => 'pending', 'review_note' => null, 'updated_at' => now(),
            ];
            if (isset($data['experience_years'])) {
                $values['experience_years'] = $data['experience_years'];
            }

            if ($profile) {
                DB::table('worker_profiles')->where('user_id', $id)->update($values);
            } else {
                DB::table('worker_profiles')->insert($values + ['user_id' => $id, 'created_at' => now()]);
            }
            foreach (['areas' => 'area', 'categories' => 'category'] as $table => $key) {
                DB::table('worker_'.$table)->where('worker_id', $id)->delete();
                DB::table('worker_'.$table)->insert(array_map(
                    fn ($entry) => ['worker_id' => $id, $key.'_id' => $entry],
                    $data[$key.'_ids'],
                ));
            }
            $this->identity->save($user, $data);
            AccountActivity::record($user, 'worker_submitted', $source);

            return $this->find($id, private: true);
        }, attempts: 3);
    }

    public function reviewRules(): array
    {
        return [
            'status' => 'required|in:approved,rejected',
            'review_note' => 'required_if:status,rejected|nullable|string|max:2000',
        ];
    }

    public function review(User $actor, int $worker, array $data): object
    {
        return DB::transaction(function () use ($actor, $worker, $data) {
            $user = User::lockForUpdate()->findOrFail($worker);
            $query = DB::table('worker_profiles')->where('user_id', $worker);
            $profile = (clone $query)->first();
            abort_unless($profile, 404);
            abort_if($data['status'] === 'approved' && (! $user->hasVerifiedEmail() || $user->suspended_at), 409, 'Tài khoản phải được kích hoạt và mở khóa trước khi duyệt hồ sơ.');
            $note = $data['review_note'] ?? null;
            if ($profile->status !== $data['status'] || $profile->review_note !== $note) {
                $query->update(['status' => $data['status'], 'review_note' => $note, 'updated_at' => now()]);
                if ($profile->status !== 'approved' && $data['status'] === 'approved' && $user->active_role !== 'worker') {
                    $user->active_role = 'worker';
                    $user->save();
                }
                AccountActivity::record($user, 'worker_'.$data['status'], 'admin', $actor);
            }

            return $query->first();
        }, attempts: 3);
    }

    public function find(int $id, bool $private = false): object
    {
        $query = $private ? DB::table('worker_profiles') : $this->approved();
        $profile = $query->where('worker_profiles.user_id', $id)->first('worker_profiles.*');
        abort_unless($profile, 404);
        if (! $private) {
            unset($profile->review_note, $profile->status, $profile->experience_years);
        } else {
            $profile->phone = User::whereKey($id)->value('phone');
            $profile->province_code = DB::table('worker_areas')->join('areas', 'areas.id', '=', 'worker_areas.area_id')
                ->where('worker_areas.worker_id', $id)->whereNotNull('areas.province_code')
                ->orderBy('areas.id')->value('areas.province_code');
            foreach ($this->identity->metadata($id) as $key => $value) {
                $profile->{$key} = $value;
            }
        }
        $profile->available = (bool) $profile->available;
        $profile->is_team = (bool) $profile->is_team;
        $profile->area_ids = DB::table('worker_areas')->where('worker_id', $id)->orderBy('area_id')->pluck('area_id');
        $profile->category_ids = DB::table('worker_categories')->where('worker_id', $id)->orderBy('category_id')->pluck('category_id');

        return $profile;
    }

    public function approved(): Builder
    {
        return DB::table('worker_profiles')
            ->join('users', 'users.id', '=', 'worker_profiles.user_id')
            ->where('worker_profiles.status', 'approved')
            ->whereNull('users.suspended_at')
            ->whereNull('users.deleted_at')
            ->whereNotNull('users.email_verified_at');
    }
}
