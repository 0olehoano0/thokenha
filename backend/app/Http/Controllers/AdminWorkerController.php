<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WorkerIdentity;
use App\Services\WorkerProfiles;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminWorkerController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate(['status' => 'nullable|in:pending,approved,rejected', 'q' => 'nullable|string|max:120']);
        $status = array_key_exists('status', $filter) ? $filter['status'] : 'pending';
        $query = DB::table('worker_profiles')->join('users', 'users.id', '=', 'worker_profiles.user_id')
            ->whereNull('users.deleted_at')->select([
                'worker_profiles.user_id', 'worker_profiles.display_name', 'worker_profiles.status', 'worker_profiles.is_team',
                'worker_profiles.updated_at', 'users.email', 'users.email_verified_at', 'users.suspended_at',
            ]);
        if ($status !== null) {
            $query->where('worker_profiles.status', $status);
        }
        if (! empty($filter['q'])) {
            $term = '%'.$filter['q'].'%';
            $query->where(fn ($q) => $q->where('worker_profiles.display_name', 'like', $term)->orWhere('users.email', 'like', $term));
        }

        return view('admin.workers.index', [
            'profiles' => $query->orderByDesc('worker_profiles.updated_at')->orderByDesc('worker_profiles.user_id')->paginate(20)->withQueryString(),
            'status' => $status,
            'activeAreaCount' => DB::table('areas')->where('active', true)->whereNotNull('ward_code')->count(),
            'hasCategories' => DB::table('categories')->where('active', true)->exists(),
        ]);
    }

    public function show(int $worker, WorkerProfiles $profiles): Response
    {
        $user = User::findOrFail($worker);
        $profile = $profiles->find($worker, private: true);

        return response()->view('admin.workers.show', [
            'account' => $user,
            'profile' => $profile,
            'areas' => DB::table('areas')->leftJoin('provinces', 'areas.province_code', '=', 'provinces.code')
                ->whereIn('areas.id', $profile->area_ids)->orderBy('provinces.name')->orderBy('areas.name')
                ->get(['areas.name', 'provinces.name as province'])
                ->map(fn ($area) => $area->province ? $area->name.', '.$area->province : $area->name),
            'categories' => DB::table('categories')->whereIn('id', $profile->category_ids)->orderBy('name')->pluck('name'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function identityImage(Request $request, int $worker, string $side, WorkerIdentity $identity): Response
    {
        return $identity->image($request->user(), $worker, $side);
    }

    public function review(Request $request, int $worker, WorkerProfiles $profiles): RedirectResponse
    {
        $data = $request->validate($profiles->reviewRules(), [
            'status.required' => 'Cần chọn kết quả duyệt.',
            'review_note.required_if' => 'Cần nhập lý do khi từ chối hồ sơ.',
        ]);
        $profile = $profiles->review($request->user(), $worker, $data);

        return to_route('admin.workers.show', $worker)->with('status', $profile->status === 'approved' ? 'Đã duyệt hồ sơ thợ.' : 'Đã từ chối hồ sơ thợ.');
    }

    public function addArea(Request $request): RedirectResponse
    {
        $name = $request->validate(['name' => 'required|string|max:120'])['name'];
        $slug = Str::slug($name);
        if ($slug === '' || strlen($slug) > 120) {
            throw ValidationException::withMessages(['name' => 'Tên khu vực cần có chữ hoặc số và tạo được đường dẫn hợp lệ.']);
        }
        try {
            DB::table('areas')->insert(['name' => $name, 'slug' => $slug, 'active' => true]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Khu vực này đã tồn tại.']);
        }

        return to_route('admin.workers.index')->with('status', 'Đã thêm khu vực nhận đăng ký.');
    }
}
