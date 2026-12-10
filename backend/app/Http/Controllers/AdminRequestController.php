<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AdminRequests;
use App\Services\RequestWorkflow;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminRequestController extends Controller
{
    public function __construct(private AdminRequests $moderation) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:120',
            'status' => ['nullable', Rule::in(array_keys(AdminRequests::STATUS_LABELS))],
            'area_id' => 'nullable|integer|min:1',
            'coordinator_id' => 'nullable|integer|min:1',
            'unanswered' => 'sometimes|boolean',
            'moderation' => 'nullable|in:pending,approved,deleted',
        ]);
        $query = $this->moderation->filter($this->query(), $filters);
        if (! empty($filters['q'])) {
            $search = ltrim($filters['q'], '#');
            $term = '%'.$filters['q'].'%';
            $query->where(function (Builder $query) use ($search, $term) {
                $query->where('service_requests.title', 'like', $term)
                    ->orWhere('customers.name', 'like', $term)->orWhere('customers.email', 'like', $term)
                    ->orWhereRaw('COALESCE(service_requests.contact_phone, customers.phone) LIKE ?', [$term]);
                if (ctype_digit($search)) {
                    $query->orWhere('service_requests.id', (int) $search);
                }
            });
        }

        return view('admin.requests.index', [
            'jobs' => $query->select([
                'service_requests.id', 'service_requests.title', 'service_requests.status', 'service_requests.created_at',
                'customers.name as customer_name', 'areas.name as area', 'categories.name as category',
                'coordinators.name as coordinator_name', 'service_requests.moderation_status', 'service_requests.deleted_at',
            ])->orderByDesc('service_requests.id')->paginate(20)->withQueryString(),
            'areas' => DB::table('areas')->leftJoin('provinces', 'areas.province_code', '=', 'provinces.code')
                ->orderBy('provinces.name')->orderBy('areas.name')->get(['areas.id', 'areas.name', 'provinces.name as province']),
            'coordinators' => $this->coordinators(),
            'statuses' => AdminRequests::STATUS_LABELS,
        ]);
    }

    public function show(int $job): Response
    {
        $entry = $this->query()->where('service_requests.id', $job)->first([
            'service_requests.*', 'customers.name as customer_name', 'customers.email as customer_email',
            'categories.name as category', 'areas.name as area', 'customers.phone as account_phone',
        ]);
        abort_unless($entry, 404);

        return response()->view('admin.requests.show', [
            'job' => $entry,
            'categories' => $entry->status === 'awaiting_classification'
                ? DB::table('categories')->where('active', true)->orderBy('name')->get(['id', 'name'])
                : collect(),
            'coordinators' => $this->coordinators(),
            'photos' => DB::table('request_photos')->where('request_id', $job)->orderBy('id')->pluck('id'),
            'offers' => DB::table('proposals')->leftJoin('worker_profiles', 'worker_profiles.user_id', '=', 'proposals.worker_id')
                ->where('request_id', $job)->orderByDesc('proposals.id')
                ->paginate(10, ['proposals.*', 'worker_profiles.display_name'], 'offers')->withQueryString()
                ->through(function (object $offer) {
                    $offer->items = $offer->items ? json_decode($offer->items, true, flags: JSON_THROW_ON_ERROR) : [];

                    return $offer;
                }),
            'appointments' => DB::table('appointments')->leftJoin('worker_profiles', 'worker_profiles.user_id', '=', 'appointments.worker_id')
                ->where('request_id', $job)->orderByDesc('appointments.id')
                ->paginate(10, ['appointments.*', 'worker_profiles.display_name'], 'appointments')->withQueryString(),
            'events' => DB::table('request_events')->join('users', 'users.id', '=', 'request_events.actor_id')
                ->where('request_id', $job)->orderByDesc('request_events.id')
                ->paginate(15, ['request_events.*', 'users.name as actor'], 'events')->withQueryString()
                ->through(function (object $event) {
                    $event->details = $event->details ? json_decode($event->details, true, flags: JSON_THROW_ON_ERROR) : [];

                    return $event;
                }),
            'statuses' => AdminRequests::STATUS_LABELS,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function classify(Request $request, int $job): RedirectResponse
    {
        $data = $request->validate($this->moderation->categoryRules(), ['category_id.required' => 'Cần chọn danh mục.']);
        $this->moderation->classify($request->user(), $job, $data['category_id']);

        return to_route('admin.requests.show', $job)->with('status', 'Đã phân loại tin đăng.');
    }

    public function approve(Request $request, int $job): RedirectResponse
    {
        $this->moderation->approve($request->user(), $job);

        return to_route('admin.requests.show', $job)->with('status', 'Đã duyệt tin đăng.');
    }

    public function destroy(Request $request, int $job): RedirectResponse
    {
        $data = $request->validate(['confirm' => 'accepted', 'delete_reason' => 'nullable|string|max:2000']);
        $this->moderation->delete($request->user(), $job, $data['delete_reason'] ?? null);

        return to_route('admin.requests.index')->with('status', 'Đã xóa tin khỏi danh sách hoạt động.');
    }

    public function assign(Request $request, int $job): RedirectResponse
    {
        $data = $request->validate($this->moderation->coordinatorRules());
        $this->moderation->assign($request->user(), $job, $data['coordinator_id']);

        return to_route('admin.requests.show', $job)->with('status', 'Đã cập nhật người phụ trách.');
    }

    public function cancel(Request $request, int $job, RequestWorkflow $workflow): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:2000'], ['reason.required' => 'Cần nhập lý do hủy.']);
        $workflow->cancel($request->user(), $job, $data['reason']);

        return to_route('admin.requests.show', $job)->with('status', 'Đã hủy tin đăng.');
    }

    private function query(): Builder
    {
        return DB::table('service_requests')->join('users as customers', 'customers.id', '=', 'service_requests.customer_id')
            ->join('areas', 'areas.id', '=', 'service_requests.area_id')
            ->leftJoin('categories', 'categories.id', '=', 'service_requests.category_id')
            ->leftJoin('users as coordinators', 'coordinators.id', '=', 'service_requests.coordinator_id');
    }

    private function coordinators(): Collection
    {
        return User::where('is_admin', true)->whereNotNull('email_verified_at')->whereNull('suspended_at')
            ->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }
}
