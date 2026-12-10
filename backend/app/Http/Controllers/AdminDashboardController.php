<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function __invoke(): View
    {
        $requests = DB::table('service_requests')->join('areas', 'areas.id', '=', 'service_requests.area_id')
            ->leftJoin('categories', 'categories.id', '=', 'service_requests.category_id')
            ->whereNull('service_requests.deleted_at')
            ->select([
                'service_requests.id', 'service_requests.title', 'service_requests.status', 'service_requests.created_at',
                'service_requests.moderation_status', 'service_requests.deleted_at',
                'areas.name as area', 'categories.name as category',
            ])
            ->orderByDesc('service_requests.id')->paginate(8, pageName: 'requests');

        $pendingWorkers = DB::table('worker_profiles')->where('status', 'pending')
            ->whereIn('user_id', User::query()->select('id'));
        $workerQueue = (clone $pendingWorkers)->orderBy('updated_at')
            ->orderBy('user_id')->limit(6)->get(['user_id', 'display_name', 'is_team', 'updated_at']);

        $supportQueue = DB::table('support_tickets')->whereIn('status', ['open', 'in_review'])->orderBy('created_at')->orderBy('id')
            ->limit(6)->get(['id', 'request_id', 'kind', 'status']);

        return view('admin.dashboard', [
            'requests' => $requests,
            'workerQueue' => $workerQueue,
            'supportQueue' => $supportQueue,
            'counts' => [
                'requests' => $requests->total(),
                'workers' => $pendingWorkers->count(),
                'tickets' => DB::table('support_tickets')->whereIn('status', ['open', 'in_review'])->count(),
                'users' => User::whereNotNull('email_verified_at')->whereNull('suspended_at')->count(),
            ],
        ]);
    }
}
