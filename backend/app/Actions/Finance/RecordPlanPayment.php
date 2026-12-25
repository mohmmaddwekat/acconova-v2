<?php

namespace App\Actions\Finance;

use App\Models\PaymentPlan;
use App\Models\PaymentRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class RecordPlanPayment
{
    /**
     * Record that an installment was paid or received and move the plan to its next due date.
     * Recording is manual; no external money transfer is performed.
     *
     * @param  array<string, mixed>  $data  validated payment input including due_on
     */
    public function execute(User $user, int|string $planId, array $data): PaymentRecord
    {
        return DB::transaction(function () use ($user, $planId, $data): PaymentRecord {
            $item = PaymentPlan::query()->lockForUpdate()->findOrFail($planId);
            abort_unless($item->active && $item->next_due_on->format('Y-m-d') === $data['due_on'], 409);

            $record = PaymentRecord::create([
                ...$data, 'payment_plan_id' => $item->id, 'created_by' => $user->id,
                'title' => $item->title, 'direction' => $item->direction, 'currency' => $item->currency,
            ]);

            $due = CarbonImmutable::parse($data['due_on']);

            if ($item->frequency === 'once') {
                $item->active = false;
            } elseif ($item->frequency === 'daily') {
                $item->next_due_on = $due->addDays($item->interval_count);
            } elseif ($item->frequency === 'weekly') {
                $item->next_due_on = $due->addWeeks($item->interval_count);
            } else {
                $next = $item->frequency === 'monthly' ? $due->startOfMonth()->addMonths($item->interval_count) : $due->startOfMonth()->addYears($item->interval_count);
                $item->next_due_on = $next->day(min($item->anchor_day, $next->daysInMonth));
            }

            $item->save();

            return $record;
        }, 3);
    }
}
