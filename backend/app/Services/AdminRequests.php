<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminRequests
{
    public const STATUS_LABELS = [
        'awaiting_classification' => 'Chờ phân loại',
        'awaiting_offer' => 'Chờ đề nghị',
        'awaiting_confirmation' => 'Chờ xác nhận',
        'booked' => 'Đã đặt lịch',
        'awaiting_survey' => 'Chờ khảo sát',
        'survey_booked' => 'Đã hẹn khảo sát',
        'quotes_received' => 'Đã có báo giá',
        'team_selected' => 'Đã chọn đội',
        'in_progress' => 'Đang thực hiện',
        'awaiting_customer' => 'Chờ khách xác nhận',
        'completed' => 'Hoàn thành',
        'cancelled' => 'Đã hủy',
        'expired' => 'Hết hạn',
    ];

    public function __construct(
        private RequestAccess $access,
        private RequestEvents $events,
        private RequestWorkflow $workflow,
        private RequestExpiry $expiry,
    ) {}

    public function filter(Builder $query, array $filters): Builder
    {
        $this->expiry->sweep();
        $moderation = $filters['moderation'] ?? null;
        if ($moderation === 'deleted') {
            $query->whereNotNull('service_requests.deleted_at');
        } else {
            $query->whereNull('service_requests.deleted_at');
            if ($moderation !== null) {
                $query->where('service_requests.moderation_status', $moderation);
            }
        }
        foreach (['status', 'area_id', 'coordinator_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where('service_requests.'.$field, $filters[$field]);
            }
        }
        if (! empty($filters['unanswered'])) {
            $query->whereIn('service_requests.status', ['awaiting_classification', 'awaiting_offer', 'awaiting_survey'])
                ->whereNotExists(fn ($q) => $q->from('proposals')->whereColumn('request_id', 'service_requests.id')
                    ->whereColumn('round', 'service_requests.round'));
        }

        return $query;
    }

    public function categoryRules(): array
    {
        return ['category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('active', true)]];
    }

    public function coordinatorRules(): array
    {
        return ['coordinator_id' => ['present', 'nullable', 'integer', Rule::exists('users', 'id')->where(
            fn ($q) => $q->where('is_admin', true)->whereNotNull('email_verified_at')->whereNull('suspended_at')->whereNull('deleted_at')
        )]];
    }

    public function classify(User $actor, int $job, int $categoryId): object
    {
        return DB::transaction(function () use ($actor, $job, $categoryId) {
            $entry = $this->access->job($job, lock: true);
            if ($entry->category_id === $categoryId) {
                return $entry;
            }
            abort_unless($entry->status === 'awaiting_classification', 409, 'Tin này đã được phân loại hoặc đã đổi trạng thái.');
            $category = DB::table('categories')->where('active', true)->find($categoryId);
            abort_unless($category, 422, 'Danh mục này hiện không mở.');
            $status = RequestWorkflow::initialStatus($category->kind);
            DB::table('service_requests')->where('id', $job)->update([
                'category_id' => $category->id, 'kind' => $category->kind, 'status' => $status, 'updated_at' => now(),
            ]);
            $this->events->record($entry, $actor, 'classified', $status, ['category_id' => $category->id]);
            $this->events->notify($entry->customer_id, 'request_classified', $job);
            $classified = $this->access->job($job);
            $this->events->notifyPool($classified, $this->access);

            return $classified;
        }, attempts: 3);
    }

    public function assign(User $actor, int $job, ?int $coordinator): object
    {
        return DB::transaction(function () use ($actor, $job, $coordinator) {
            $entry = $this->access->job($job, lock: true);
            if ($entry->coordinator_id === $coordinator) {
                return $entry;
            }
            $data = ['coordinator_id' => $coordinator];
            DB::table('service_requests')->where('id', $job)->update($data + ['updated_at' => now()]);
            $this->events->record($entry, $actor, 'coordinator_assigned', details: $data);
            if ($coordinator !== null) {
                $this->events->notify($coordinator, 'coordinator_assigned', $job);
            }

            return $this->access->job($job);
        }, attempts: 3);
    }

    public function approve(User $actor, int $job): object
    {
        abort_unless($actor->is_admin, 403);

        return DB::transaction(function () use ($actor, $job) {
            $entry = $this->access->job($job, lock: true);
            abort_if($entry->status === 'expired', 409, 'Tin đã hết hạn. Cần đăng tin mới.');
            if ($entry->moderation_status === 'approved') {
                return $entry;
            }

            abort_unless(in_array($entry->status, ['awaiting_offer', 'awaiting_survey'], true)
                && $entry->category_id !== null, 409, 'Cần phân loại tin trước khi duyệt. Chỉ tin đang mở mới có thể được duyệt.');
            abort_unless(DB::table('categories')->where('active', true)->where('id', $entry->category_id)->exists(), 409, 'Danh mục hiện không mở.');
            abort_unless(DB::table('areas')->where('active', true)->where('id', $entry->area_id)->exists(), 409, 'Khu vực hiện không mở.');

            DB::table('service_requests')->where('id', $job)->update(['moderation_status' => 'approved', 'updated_at' => now()]);
            $this->events->record($entry, $actor, 'approved');
            $this->events->notify($entry->customer_id, 'request_approved', $job);
            $approved = $this->access->job($job);
            $this->events->notifyPool($approved, $this->access);

            return $approved;
        }, attempts: 3);
    }

    public function delete(User $actor, int $job, ?string $reason = null): void
    {
        abort_unless($actor->is_admin, 403);

        DB::transaction(function () use ($actor, $job, $reason) {
            $entry = $this->access->job($job, lock: true, includeDeleted: true);
            if ($entry->deleted_at !== null) {
                return;
            }

            if (! in_array($entry->status, ['completed', 'cancelled', 'expired'], true)) {
                $entry = $this->workflow->cancel($actor, $job, $reason ?? 'Quản trị viên đã xóa tin đăng.');
            }
            DB::table('service_requests')->where('id', $job)->update(['deleted_at' => now(), 'updated_at' => now()]);
            $this->events->record($entry, $actor, 'deleted', details: $reason === null ? [] : ['reason' => $reason]);
        }, attempts: 3);
    }
}
