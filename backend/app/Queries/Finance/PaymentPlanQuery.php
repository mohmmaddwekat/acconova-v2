<?php

namespace App\Queries\Finance;

use App\Models\PaymentPlan;
use App\Models\PaymentRecord;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class PaymentPlanQuery
{
    /**
     * @param  array<string, mixed>  $filters  validated status, direction and per_page
     * @return LengthAwarePaginator<int, PaymentPlan>
     */
    public function page(array $filters): LengthAwarePaginator
    {
        return PaymentPlan::query()->withCount('records')
            ->where('active', ($filters['status'] ?? 'active') === 'active')
            ->when($filters['direction'] ?? null, fn ($query, $direction) => $query->where('direction', $direction))
            ->orderBy('next_due_on')->orderBy('id')
            ->paginate($filters['per_page'] ?? 25);
    }

    /**
     * @return LengthAwarePaginator<int, PaymentRecord>
     */
    public function historyPage(int $perPage): LengthAwarePaginator
    {
        return PaymentRecord::query()->latest('paid_on')->latest('id')->paginate($perPage);
    }

    /**
     * Active plans whose reminder window has opened.
     *
     * @return Collection<int, PaymentPlan>
     */
    public function dueForReminder(): Collection
    {
        return PaymentPlan::where('active', true)->whereDate('next_due_on', '<=', today()->addDays(30))
            ->get()->filter(fn (PaymentPlan $plan): bool => $plan->next_due_on->lte(today()->addDays($plan->reminder_days)));
    }
}
