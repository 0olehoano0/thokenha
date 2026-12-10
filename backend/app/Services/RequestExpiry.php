<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RequestExpiry
{
    public const DAYS = 5;

    private const WAITING = [
        'awaiting_classification', 'awaiting_offer', 'awaiting_confirmation',
        'awaiting_survey', 'survey_booked', 'quotes_received',
    ];

    public function since(): Carbon
    {
        return now()->subDays(self::DAYS);
    }

    public function deadline(object $job): ?string
    {
        return $job->created_at === null ? null : Carbon::parse($job->created_at)->addDays(self::DAYS)->toISOString();
    }

    public function assertInWindow(object $job): void
    {
        abort_if($job->status === 'expired' || ($job->created_at !== null
            && Carbon::parse($job->created_at)->lte($this->since())), 409, 'Tin đã hết hạn. Vui lòng tạo tin mới.');
    }

    public function sweep(?int $job = null, ?int $customer = null): int
    {
        $count = 0;
        $this->due()->when($job !== null, fn (Builder $query) => $query->where('id', $job))
            ->when($customer !== null, fn (Builder $query) => $query->where('customer_id', $customer))
            ->select('id')->chunkById(100, function ($jobs) use (&$count) {
                foreach ($jobs as $candidate) {
                    $count += DB::transaction(function () use ($candidate) {
                        $job = $this->due()->where('id', $candidate->id)->lockForUpdate()->first();
                        if (! $job) {
                            return 0;
                        }

                        if ($job->active_appointment_id !== null) {
                            DB::table('appointments')->where('id', $job->active_appointment_id)->where('status', 'pending')
                                ->update([
                                    'status' => 'cancelled', 'cancelled_at' => now(),
                                    'cancel_reason' => 'Tin đã hết hạn.', 'updated_at' => now(),
                                ]);
                        }

                        return DB::table('service_requests')->where('id', $job->id)
                            ->update(['status' => 'expired', 'active_appointment_id' => null, 'updated_at' => now()]);
                    }, attempts: 3);
                }
            });

        return $count;
    }

    private function due(): Builder
    {
        return DB::table('service_requests')->whereNull('deleted_at')->whereIn('status', self::WAITING)
            ->where('created_at', '<=', $this->since())
            ->whereNotExists(fn (Builder $query) => $query->from('appointments')
                ->whereColumn('appointments.id', 'service_requests.active_appointment_id')
                ->where('appointments.status', 'confirmed'));
    }
}
