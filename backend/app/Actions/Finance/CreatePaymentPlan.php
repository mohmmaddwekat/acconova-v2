<?php

namespace App\Actions\Finance;

use App\Models\PaymentPlan;
use Carbon\CarbonImmutable;

class CreatePaymentPlan
{
    /**
     * @param  array<string, mixed>  $data  validated plan input
     */
    public function execute(array $data): PaymentPlan
    {
        $data['interval_count'] = $data['frequency'] === 'once' ? 1 : ($data['interval_count'] ?? 1);
        $data['anchor_day'] = CarbonImmutable::parse($data['next_due_on'])->day;

        return PaymentPlan::create($data);
    }
}
