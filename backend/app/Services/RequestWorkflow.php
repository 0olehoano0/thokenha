<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RequestWorkflow
{
    public function __construct(private RequestAccess $access, private RequestEvents $events, private RequestExpiry $expiry) {}

    public static function initialStatus(?string $kind): string
    {
        return match ($kind) {
            null => 'awaiting_classification',
            'renovation' => 'awaiting_survey',
            default => 'awaiting_offer',
        };
    }

    public function propose(User $actor, int $id, array $data): object
    {
        return DB::transaction(function () use ($actor, $id, $data) {
            $job = $this->access->job($id, lock: true);
            $this->expiry->assertInWindow($job);
            abort_unless($this->access->visibleJobs($actor, 'available')->where('id', $id)->exists(), 403);
            $kind = $data['kind'];
            $renovation = $job->kind === 'renovation';
            abort_unless($renovation === ($kind !== 'repair'), 422, 'Loại đề nghị không phù hợp.');

            if ($kind === 'quote') {
                $surveyDone = DB::table('appointments')->join('proposals', 'proposals.id', '=', 'appointments.proposal_id')
                    ->where('appointments.request_id', $id)->where('appointments.kind', 'survey')
                    ->where('appointments.worker_id', $actor->id)->where('appointments.status', 'completed')
                    ->where('proposals.round', $job->round)->exists();
                abort_unless($surveyDone, 409, 'Cần hoàn thành khảo sát trước khi gửi báo giá.');
            }

            $query = DB::table('proposals')->where([
                'request_id' => $id, 'round' => $job->round, 'worker_id' => $actor->id, 'kind' => $kind,
            ]);
            $previous = $query->first();
            abort_if($previous && $previous->status !== 'pending', 409, 'Đề nghị này đã được xử lý.');

            $values = [
                'scheduled_at' => $kind === 'quote' ? null : Carbon::parse($data['scheduled_at'])->utc(),
                'estimated_price' => $kind === 'quote' ? array_sum(array_column($data['items'], 'amount')) : ($data['estimated_price'] ?? null),
                'survey_fee' => $kind === 'quote' ? null : ($data['survey_fee'] ?? null),
                'items' => $kind === 'quote' ? json_encode($data['items'], JSON_THROW_ON_ERROR) : null,
                'duration_days' => $kind === 'quote' ? $data['duration_days'] : null,
                'warranty' => $kind === 'quote' ? ($data['warranty'] ?? null) : null,
                'note' => $data['note'] ?? null,
                'updated_at' => now(),
            ];

            if ($previous) {
                $query->update($values);
                $proposal = $previous->id;
            } else {
                $proposal = DB::table('proposals')->insertGetId($values + [
                    'request_id' => $id, 'worker_id' => $actor->id, 'round' => $job->round,
                    'kind' => $kind, 'created_at' => now(),
                ]);
            }

            $status = $kind === 'quote' ? 'quotes_received' : $job->status;
            $this->change($job, $actor, $previous ? 'proposal_updated' : 'proposal_received', $status, details: ['proposal_id' => $proposal]);
            $this->events->notify($job->customer_id, 'proposal_received', $id);

            return $this->proposal($proposal, $id);
        }, attempts: 3);
    }

    public function select(User $actor, int $id, int $proposalId): object
    {
        return DB::transaction(function () use ($actor, $id, $proposalId) {
            $job = $this->access->job($id, lock: true);
            $this->customer($actor, $job);
            $this->expiry->assertInWindow($job);
            $proposal = $this->proposal($proposalId, $id);
            abort_unless($proposal->round === $job->round && $job->status !== 'cancelled', 409);

            if ($proposal->status === 'selected') {
                return $job;
            }
            abort_unless($proposal->status === 'pending' && in_array($job->status, RequestAccess::OPEN, true), 409);
            abort_if($job->active_appointment_id, 409, 'Yêu cầu đã có một lịch đang hiệu lực.');
            abort_unless($this->access->workerPool($job->area_id, $job->category_id)->where('users.id', $proposal->worker_id)->exists(), 409, 'Thợ hiện không nhận việc.');

            $changes = [];
            if ($proposal->kind === 'quote') {
                abort_unless($job->status === 'quotes_received', 409);
                $changes = ['worker_id' => $proposal->worker_id, 'selected_proposal_id' => $proposalId];
                $status = 'team_selected';
            } else {
                abort_if(Carbon::parse($proposal->scheduled_at)->isPast(), 409, 'Khung giờ này đã qua.');
                $survey = $proposal->kind === 'survey';
                $appointment = DB::table('appointments')->insertGetId([
                    'request_id' => $id, 'proposal_id' => $proposalId, 'worker_id' => $proposal->worker_id,
                    'kind' => $proposal->kind, 'status' => $survey ? 'confirmed' : 'pending',
                    'scheduled_at' => $proposal->scheduled_at,
                    'customer_confirmed_at' => $survey ? now() : null,
                    'worker_confirmed_at' => $survey ? $proposal->updated_at : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $changes['active_appointment_id'] = $appointment;
                if ($survey) {
                    $this->recordFee($id, $appointment, $proposal->worker_id, 'survey');
                    $status = $job->status === 'quotes_received' ? 'quotes_received' : 'survey_booked';
                } else {
                    $changes += ['worker_id' => $proposal->worker_id, 'selected_proposal_id' => $proposalId];
                    $status = 'awaiting_confirmation';
                }
            }

            DB::table('proposals')->where('id', $proposalId)->update(['status' => 'selected', 'updated_at' => now()]);
            $this->change($job, $actor, 'proposal_selected', $status, $changes, ['proposal_id' => $proposalId]);
            $this->events->notify($proposal->worker_id, 'proposal_selected', $id);

            return $this->access->job($id);
        }, attempts: 3);
    }

    public function confirm(User $actor, int $id, int $appointmentId): object
    {
        return DB::transaction(function () use ($actor, $id, $appointmentId) {
            $job = $this->access->job($id, lock: true);
            $appointment = $this->appointment($appointmentId, $id);
            abort_unless(in_array($actor->id, [$job->customer_id, $appointment->worker_id], true), 403);
            abort_if($job->status === 'expired', 409, 'Tin đã hết hạn. Vui lòng tạo tin mới.');
            abort_unless($appointment->kind === 'repair' && $appointment->status !== 'cancelled', 409);
            $column = $actor->id === $job->customer_id ? 'customer_confirmed_at' : 'worker_confirmed_at';
            if ($appointment->$column) {
                return $appointment;
            }

            abort_unless($job->active_appointment_id === $appointmentId && $job->status === 'awaiting_confirmation', 409);
            abort_if(Carbon::parse($appointment->scheduled_at)->isPast(), 409, 'Khung giờ này đã qua.');
            $otherColumn = $column === 'customer_confirmed_at' ? 'worker_confirmed_at' : 'customer_confirmed_at';
            $both = $appointment->$otherColumn !== null;
            DB::table('appointments')->where('id', $appointmentId)->update([
                $column => now(), 'status' => $both ? 'confirmed' : 'pending', 'updated_at' => now(),
            ]);
            if ($both) {
                $this->recordFee($id, $appointmentId, $appointment->worker_id, 'repair');
            }

            $this->change($job, $actor, 'appointment_confirmed', $both ? 'booked' : $job->status, details: ['appointment_id' => $appointmentId]);
            $recipient = $actor->id === $job->customer_id ? $appointment->worker_id : $job->customer_id;
            $this->events->notify($recipient, 'appointment_confirmed', $id);

            return $this->appointment($appointmentId, $id);
        }, attempts: 3);
    }

    public function completeSurvey(User $actor, int $id, int $appointmentId): object
    {
        return DB::transaction(function () use ($actor, $id, $appointmentId) {
            $job = $this->access->job($id, lock: true);
            $appointment = $this->appointment($appointmentId, $id);
            abort_unless($actor->id === $appointment->worker_id, 403);
            abort_unless($appointment->kind === 'survey', 409);
            if ($appointment->status === 'completed') {
                return $appointment;
            }
            abort_unless($appointment->status === 'confirmed' && $job->active_appointment_id === $appointmentId, 409);
            $this->finishAppointment($appointmentId);
            $this->change($job, $actor, 'survey_completed', $job->status, ['active_appointment_id' => null], ['appointment_id' => $appointmentId]);
            $this->events->notify($job->customer_id, 'survey_completed', $id);

            return $this->appointment($appointmentId, $id);
        }, attempts: 3);
    }

    public function advance(User $actor, int $id, string $action): object
    {
        return DB::transaction(function () use ($actor, $id, $action) {
            $job = $this->access->job($id, lock: true);
            if ($action === 'complete') {
                $this->customer($actor, $job);
                $from = 'awaiting_customer';
                $to = 'completed';
            } else {
                abort_unless($job->worker_id === $actor->id, 403);
                [$from, $to] = $action === 'start'
                    ? [$job->kind === 'renovation' ? 'team_selected' : 'booked', 'in_progress']
                    : ['in_progress', 'awaiting_customer'];
            }
            if ($job->status === $to) {
                return $job;
            }
            abort_unless($job->status === $from, 409, 'Không thể thực hiện ở trạng thái hiện tại.');

            if ($action === 'finish') {
                $pendingCost = DB::table('cost_changes')->where(['request_id' => $id, 'round' => $job->round, 'status' => 'pending'])->exists();
                abort_if($pendingCost, 409, 'Còn chi phí phát sinh đang chờ khách xác nhận.');
            }

            $changes = [];
            if ($action === 'complete' && $job->active_appointment_id) {
                $this->finishAppointment($job->active_appointment_id);
                $changes['active_appointment_id'] = null;
            }

            $this->change($job, $actor, $action, $to, $changes);
            $recipient = $action === 'complete' ? $job->worker_id : $job->customer_id;
            $this->events->notify($recipient, 'request_'.$to, $id);

            return $this->access->job($id);
        }, attempts: 3);
    }

    public function cancel(User $actor, int $id, string $reason): object
    {
        return DB::transaction(function () use ($actor, $id, $reason) {
            $job = $this->access->job($id, lock: true);
            $appointment = $job->active_appointment_id ? $this->appointment($job->active_appointment_id, $id) : null;
            abort_unless($this->access->ownerOrAdmin($actor, $job) || $job->worker_id === $actor->id
                || $appointment?->worker_id === $actor->id, 403);
            if ($job->status === 'cancelled') {
                return $job;
            }
            abort_if(in_array($job->status, ['completed', 'expired'], true), 409, 'Tin đã kết thúc.');
            if ($appointment) {
                DB::table('appointments')->where('id', $appointment->id)->update([
                    'status' => 'cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now(),
                    'cancel_reason' => $reason, 'updated_at' => now(),
                ]);
            }
            $this->change($job, $actor, 'cancelled', 'cancelled', ['active_appointment_id' => null], ['reason' => $reason]);
            foreach (array_unique(array_filter([$job->customer_id, $job->worker_id, $appointment?->worker_id])) as $recipient) {
                if ($recipient !== $actor->id) {
                    $this->events->notify($recipient, 'request_cancelled', $id);
                }
            }

            return $this->access->job($id);
        }, attempts: 3);
    }

    public function reopen(User $actor, int $id): object
    {
        return DB::transaction(function () use ($actor, $id) {
            $job = $this->access->job($id, lock: true);
            $this->customer($actor, $job);
            $this->expiry->assertInWindow($job);
            abort_unless($job->status === 'cancelled', 409);
            if ($job->category_id !== null) {
                abort_unless(DB::table('categories')->where('id', $job->category_id)->where('active', true)->exists(), 409, 'Hạng mục đang tạm đóng.');
            }
            abort_unless(DB::table('areas')->where('id', $job->area_id)->where('active', true)->exists(), 409, 'Khu vực đang tạm đóng.');

            $this->change($job, $actor, 'reopened', self::initialStatus($job->kind), [
                'round' => $job->round + 1, 'worker_id' => null, 'selected_proposal_id' => null,
                'preferred_from' => null, 'preferred_to' => null, 'moderation_status' => 'pending',
            ]);

            return $this->access->job($id);
        }, attempts: 3);
    }

    private function customer(User $actor, object $job): void
    {
        abort_unless($actor->id === $job->customer_id, 403);
    }

    private function change(object $job, User $actor, string $event, string $status, array $changes = [], array $details = []): void
    {
        DB::table('service_requests')->where('id', $job->id)->update($changes + ['status' => $status, 'updated_at' => now()]);
        $this->events->record($job, $actor, $event, $status, $details);
    }

    private function proposal(int $id, int $job): object
    {
        $proposal = DB::table('proposals')->where(['id' => $id, 'request_id' => $job])->first();
        abort_unless($proposal, 404);
        $proposal->items = $proposal->items === null ? null : json_decode($proposal->items, true, flags: JSON_THROW_ON_ERROR);

        return $proposal;
    }

    private function appointment(int $id, int $job): object
    {
        $appointment = DB::table('appointments')->where(['id' => $id, 'request_id' => $job])->first();
        abort_unless($appointment, 404);

        return $appointment;
    }

    private function finishAppointment(int $id): void
    {
        DB::table('appointments')->where('id', $id)->update(['status' => 'completed', 'completed_at' => now(), 'updated_at' => now()]);
    }

    private function recordFee(int $job, int $appointment, int $worker, string $kind): void
    {
        DB::table('connection_fees')->insert([
            'request_id' => $job, 'appointment_id' => $appointment, 'worker_id' => $worker,
            'kind' => $kind, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
