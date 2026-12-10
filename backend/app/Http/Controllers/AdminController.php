<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AdminAccounts;
use App\Services\AdminRequests;
use App\Services\RequestEvents;
use App\Services\WorkerProfiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function __construct(private AdminRequests $moderation, private RequestEvents $events) {}

    public function users(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => 'sometimes|email|max:254', 'status' => 'sometimes|in:active,pending,suspended']);
        $query = User::query();
        if (isset($data['email'])) {
            $query->where('email', strtolower($data['email']));
        }
        match ($data['status'] ?? null) {
            'active' => $query->whereNotNull('email_verified_at')->whereNull('suspended_at'),
            'pending' => $query->whereNull('email_verified_at')->whereNull('suspended_at'),
            'suspended' => $query->whereNotNull('suspended_at'),
            default => null,
        };

        return response()->json($query->orderByDesc('id')->paginate(30));
    }

    public function userStatus(Request $request, int $user, AdminAccounts $accounts): JsonResponse
    {
        $suspend = $request->validate(['suspended' => 'required|boolean'])['suspended'];

        return response()->json($accounts->suspend($request->user(), $user, (bool) $suspend));
    }

    public function workers(Request $request): JsonResponse
    {
        $filter = $request->validate(['status' => 'sometimes|in:pending,approved,rejected']);
        $query = DB::table('worker_profiles')->join('users', 'users.id', '=', 'worker_profiles.user_id')
            ->whereNull('users.deleted_at')
            ->select(['worker_profiles.*', 'users.email', 'users.suspended_at']);
        if (isset($filter['status'])) {
            $query->where('worker_profiles.status', $filter['status']);
        }
        $profiles = $query->orderByDesc('worker_profiles.updated_at')->orderBy('worker_profiles.user_id')->paginate(30);
        $workerIds = $profiles->getCollection()->pluck('user_id');
        $areas = DB::table('worker_areas')->whereIn('worker_id', $workerIds)->get()->groupBy('worker_id');
        $categories = DB::table('worker_categories')->whereIn('worker_id', $workerIds)->get()->groupBy('worker_id');

        return response()->json($profiles->through(function ($profile) use ($areas, $categories) {
            $profile->area_ids = $areas->get($profile->user_id, collect())->pluck('area_id');
            $profile->category_ids = $categories->get($profile->user_id, collect())->pluck('category_id');

            return $profile;
        }));
    }

    public function reviewWorker(Request $request, int $worker, WorkerProfiles $profiles): JsonResponse
    {
        return response()->json($profiles->review($request->user(), $worker, $request->validate($profiles->reviewRules())));
    }

    public function requests(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => 'sometimes|string|max:32',
            'area_id' => 'sometimes|integer|min:1',
            'coordinator_id' => 'sometimes|integer|min:1',
            'unanswered' => 'sometimes|boolean',
            'moderation' => 'sometimes|in:pending,approved,deleted',
        ]);
        $query = DB::table('service_requests')->select([
            'id', 'customer_id', 'title', 'category_id', 'area_id', 'kind', 'status', 'moderation_status', 'coordinator_id', 'created_at', 'updated_at', 'deleted_at',
        ]);

        return response()->json($this->moderation->filter($query, $filters)->orderByDesc('id')->paginate(30));
    }

    public function classify(Request $request, int $job): JsonResponse
    {
        $data = $request->validate($this->moderation->categoryRules());

        return response()->json($this->moderation->classify($request->user(), $job, $data['category_id']));
    }

    public function approveRequest(Request $request, int $job): JsonResponse
    {
        return response()->json($this->moderation->approve($request->user(), $job));
    }

    public function deleteRequest(Request $request, int $job): JsonResponse
    {
        $data = $request->validate(['reason' => 'nullable|string|max:2000']);
        $this->moderation->delete($request->user(), $job, $data['reason'] ?? null);

        return response()->json(status: 204);
    }

    public function assign(Request $request, int $job): JsonResponse
    {
        $data = $request->validate($this->moderation->coordinatorRules());

        return response()->json($this->moderation->assign($request->user(), $job, $data['coordinator_id']));
    }

    public function tickets(Request $request): JsonResponse
    {
        return $this->filtered('support_tickets', $request, ['open', 'in_review', 'resolved']);
    }

    public function updateTicket(Request $request, int $ticket): JsonResponse
    {
        $data = $request->validate([
            'status' => 'required|in:open,in_review,resolved',
            'resolution' => 'required_if:status,resolved|nullable|string|max:4000',
        ]);

        return response()->json(DB::transaction(function () use ($ticket, $data, $request) {
            $query = DB::table('support_tickets')->where('id', $ticket);
            $entry = $query->lockForUpdate()->first();
            abort_unless($entry, 404);
            $query->update($data + ['handled_by' => $request->user()->id, 'updated_at' => now()]);
            $this->events->notify($entry->reporter_id, 'support_updated', $entry->request_id);

            return $query->first();
        }, attempts: 3));
    }

    public function fees(Request $request): JsonResponse
    {
        return $this->filtered('connection_fees', $request, ['eligible', 'collected', 'refunded', 'waived']);
    }

    public function updateFee(Request $request, int $fee): JsonResponse
    {
        $data = $request->validate([
            'status' => 'required|in:collected,refunded,waived',
            'amount' => 'nullable|required_if:status,collected|integer|min:1|max:1000000000000',
            'refund_reason' => 'nullable|required_if:status,refunded|string|max:2000',
        ]);

        return response()->json(DB::transaction(function () use ($fee, $data) {
            $query = DB::table('connection_fees')->where('id', $fee);
            $entry = $query->lockForUpdate()->first();
            abort_unless($entry, 404);
            if ($entry->status === $data['status']) {
                return $entry;
            }
            $values = match ($data['status']) {
                'collected' => ['amount' => $data['amount'], 'collected_at' => now()],
                'refunded' => ['refund_reason' => $data['refund_reason'], 'refunded_at' => now()],
                'waived' => [],
            };
            abort_unless($entry->status === ($data['status'] === 'refunded' ? 'collected' : 'eligible'), 409);
            $query->update($values + ['status' => $data['status'], 'updated_at' => now()]);
            $this->events->notify($entry->worker_id, 'connection_fee_updated', $entry->request_id);

            return $query->first();
        }, attempts: 3));
    }

    public function metrics(Request $request): JsonResponse
    {
        $dates = $request->validate(['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from']);
        $from = Carbon::parse($dates['from'])->startOfDay();
        $to = Carbon::parse($dates['to'])->endOfDay();
        abort_if($from->diffInDays($to) >= 366, 422, 'Khoảng thời gian tối đa 366 ngày.');

        $jobs = DB::table('service_requests')->whereBetween('created_at', [$from, $to]);
        $firstProposals = DB::table('proposals')->selectRaw('request_id, MIN(created_at) AS responded_at')->groupBy('request_id');
        $responded = (clone $jobs)->joinSub($firstProposals, 'first_response', 'service_requests.id', '=', 'first_response.request_id')
            ->select(['service_requests.id', 'service_requests.created_at', 'first_response.responded_at']);
        $seconds = 0;
        $responses = 0;
        foreach ($responded->lazyById(200, 'service_requests.id', 'id') as $entry) {
            $seconds += Carbon::parse($entry->created_at)->diffInSeconds(Carbon::parse($entry->responded_at));
            $responses++;
        }
        $fees = DB::table('connection_fees');
        $collected = (clone $fees)->whereBetween('collected_at', [$from, $to]);
        $refunded = (clone $fees)->whereBetween('refunded_at', [$from, $to]);
        $booked = DB::table('connection_fees')->whereBetween('created_at', [$from, $to]);
        $completed = DB::table('request_events')->where('type', 'complete')->whereBetween('created_at', [$from, $to]);

        return response()->json([
            'requests_created' => $jobs->count(),
            'requests_classified' => (clone $jobs)->whereNotNull('category_id')->count(),
            'requests_responded' => $responses,
            'average_first_response_seconds' => $responses ? round($seconds / $responses) : null,
            'requests_booked' => $booked->distinct()->count('request_id'),
            'requests_completed' => $completed->distinct()->count('request_id'),
            'fees_collected' => $collected->count(),
            'workers_paid' => (clone $collected)->distinct()->count('worker_id'),
            'fees_refunded' => $refunded->count(),
            'collected_vnd' => (int) $collected->sum('amount'),
            'refunded_vnd' => (int) $refunded->sum('amount'),
        ]);
    }

    private function filtered(string $table, Request $request, array $statuses): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in($statuses)], 'request_id' => 'sometimes|integer|min:1',
        ]);

        return response()->json(DB::table($table)->where($filters)->orderByDesc('id')->paginate(30));
    }
}
