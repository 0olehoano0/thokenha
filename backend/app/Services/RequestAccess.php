<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class RequestAccess
{
    public const OPEN = ['awaiting_offer', 'awaiting_survey', 'survey_booked', 'quotes_received'];

    public function __construct(private RequestExpiry $expiry) {}

    public function job(int $id, bool $lock = false, bool $includeDeleted = false): object
    {
        $this->expiry->sweep(job: $id);
        $query = DB::table('service_requests')->where('id', $id);
        if (! $includeDeleted) {
            $query->whereNull('deleted_at');
        }
        $job = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_unless($job, 404);

        return $job;
    }

    public function workerPool(int $area, int $category): Builder
    {
        return $this->eligibleWorkers()
            ->whereExists(fn (Builder $q) => $q->from('worker_areas')->whereColumn('worker_id', 'worker_profiles.user_id')->where('area_id', $area))
            ->whereExists(fn (Builder $q) => $q->from('worker_categories')->whereColumn('worker_id', 'worker_profiles.user_id')->where('category_id', $category));
    }

    public function openListings(): Builder
    {
        return DB::table('service_requests')
            ->join('areas', 'areas.id', '=', 'service_requests.area_id')
            ->join('categories', 'categories.id', '=', 'service_requests.category_id')
            ->join('users', 'users.id', '=', 'service_requests.customer_id')
            ->where('service_requests.moderation_status', 'approved')
            ->whereIn('service_requests.status', self::OPEN)
            ->where('service_requests.created_at', '>', $this->expiry->since())
            ->whereNull('service_requests.deleted_at')
            ->whereNull('service_requests.worker_id')
            ->whereNull('users.deleted_at')
            ->whereNull('users.suspended_at')
            ->whereNotNull('users.email_verified_at')
            ->where('areas.active', true)
            ->where('categories.active', true);
    }

    public function canApply(User $user, object $job): bool
    {
        if ($user->active_role !== 'worker') {
            return $this->visibleJobs($user, 'available')->where('id', $job->id)->exists();
        }

        return $job->customer_id !== $user->id
            && $this->openListings()->where('service_requests.id', $job->id)->exists()
            && $this->workerCanAccept($user->id);
    }

    public function workerCanAccept(int $worker): bool
    {
        return $this->eligibleWorkers()->where('users.id', $worker)->exists();
    }

    public function visibleJobs(User $user, string $scope): Builder
    {
        $query = DB::table('service_requests')->whereNull('deleted_at');
        if ($scope === 'customer') {
            $this->expiry->sweep(customer: $user->id);

            return $query->where('customer_id', $user->id);
        }

        $query->where('moderation_status', 'approved');
        if ($scope === 'worker_completed') {
            return $query->where('worker_id', $user->id)->where('status', 'completed');
        }
        if ($scope === 'available') {
            return $query->where('customer_id', '!=', $user->id)->whereIn('status', self::OPEN)
                ->where('service_requests.created_at', '>', $this->expiry->since())
                ->whereExists(fn (Builder $q) => $q->from('areas')->whereColumn('areas.id', 'service_requests.area_id')->where('active', true))
                ->whereExists(fn (Builder $q) => $q->from('categories')->whereColumn('categories.id', 'service_requests.category_id')->where('active', true))
                ->whereExists(fn (Builder $q) => $this->participationMatch($q, $user));
        }

        return $query->where('customer_id', '!=', $user->id)
            ->where(fn (Builder $q) => $q->where('worker_id', $user->id)
                ->orWhereExists(fn (Builder $proposal) => $proposal->from('proposals')
                    ->whereColumn('request_id', 'service_requests.id')->where('worker_id', $user->id)));
    }

    public function canView(User $user, object $job): bool
    {
        return $this->ownerOrAdmin($user, $job) || ($job->moderation_status === 'approved' && (
            $this->engaged($user->id, $job, currentRound: true)
            || $this->canApply($user, $job)
        ));
    }

    public function ownerOrAdmin(User $user, object $job): bool
    {
        return $user->is_admin || $job->customer_id === $user->id;
    }

    public function engaged(int $worker, object $job, bool $currentRound = false): bool
    {
        if ($job->worker_id === $worker) {
            return true;
        }

        return DB::table('proposals')->where('request_id', $job->id)->where('worker_id', $worker)
            ->when($currentRound, fn (Builder $q) => $q->where('round', $job->round))->exists();
    }

    public function canSeeAddress(User $user, object $job): bool
    {
        if ($this->ownerOrAdmin($user, $job)) {
            return true;
        }
        if ($job->moderation_status !== 'approved' || in_array($job->status, ['completed', 'cancelled', 'expired'], true)
            || ! DB::table('worker_profiles')->where(['user_id' => $user->id, 'status' => 'approved'])->exists()) {
            return false;
        }

        if ($job->active_appointment_id && DB::table('appointments')->where([
            'id' => $job->active_appointment_id, 'request_id' => $job->id, 'worker_id' => $user->id, 'status' => 'confirmed',
        ])->whereNotNull('customer_confirmed_at')->whereNotNull('worker_confirmed_at')->exists()) {
            return true;
        }

        return $job->worker_id === $user->id && $job->kind === 'renovation'
            && in_array($job->status, ['team_selected', 'in_progress', 'awaiting_customer'], true)
            && DB::table('proposals')->where([
                'id' => $job->selected_proposal_id, 'request_id' => $job->id, 'round' => $job->round,
                'worker_id' => $user->id, 'kind' => 'quote', 'status' => 'selected',
            ])->exists();
    }

    private function eligibleWorkers(): Builder
    {
        return DB::table('worker_profiles')->join('users', 'users.id', '=', 'worker_profiles.user_id')
            ->where('worker_profiles.status', 'approved')->where('worker_profiles.available', true)
            ->whereNotNull('users.email_verified_at')->whereNull('users.suspended_at')->whereNull('users.deleted_at');
    }

    private function participationMatch(Builder $query, User $user): void
    {
        $query->from('worker_profiles')->where('worker_profiles.user_id', $user->id)
            ->where('worker_profiles.status', 'approved')->where('worker_profiles.available', true)
            ->whereExists(fn (Builder $q) => $q->from('worker_areas')->whereColumn('worker_id', 'worker_profiles.user_id')
                ->whereColumn('area_id', 'service_requests.area_id'))
            ->whereExists(fn (Builder $q) => $q->from('worker_categories')->whereColumn('worker_id', 'worker_profiles.user_id')
                ->whereColumn('category_id', 'service_requests.category_id'));
    }
}
