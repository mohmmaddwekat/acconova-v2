<?php

namespace App\Actions\Finance;

use App\Models\PaymentPlan;
use App\Models\PaymentRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TogglePaymentPlan
{
    /**
     * Pause or resume a plan. A one-time plan that already has a payment cannot be resumed.
     * The plan is locked first, so authorization happens on the locked row.
     *
     * @param  array<string, mixed>  $data  validated input with the active flag
     */
    public function execute(int|string $planId, array $data): PaymentPlan
    {
        return DB::transaction(function () use ($planId, $data): PaymentPlan {
            $item = PaymentPlan::query()->lockForUpdate()->findOrFail($planId);
            Gate::authorize('update', $item);
            abort_if($data['active'] && $item->frequency === 'once' && PaymentRecord::where('payment_plan_id', $item->id)->exists(), 409);
            $item->update($data);

            return $item;
        });
    }
}
