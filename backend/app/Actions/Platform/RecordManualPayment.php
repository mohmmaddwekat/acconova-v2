<?php

namespace App\Actions\Platform;

use App\Models\BillingManualPayment;
use App\Models\User;
use App\Services\Platform\ManualPaymentConfirmer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RecordManualPayment
{
    public function __construct(private ManualPaymentConfirmer $confirmer) {}

    /**
     * Record a payment taken outside the card gateway and activate the subscription right away.
     * The amount defaults to the plan price times the number of periods.
     *
     * @param  array<string, mixed>  $data  validated input
     */
    public function execute(User $admin, array $data): BillingManualPayment
    {
        $organizationId = (int) $data['organization_id'];
        $planKey = (string) $data['plan_key'];
        $interval = (string) $data['billing_interval'];
        $periodCount = (int) $data['period_count'];
        $reference = trim((string) ($data['reference'] ?? '')) ?: null;
        $plan = (array) config('billing.plans.'.$planKey, []);
        $defaultAmountMinor = (int) data_get($plan, $interval === 'year' ? 'display.year_amount_minor' : 'display.month_amount_minor', 0);
        $amountMinor = isset($data['amount_minor']) ? (int) $data['amount_minor'] : $defaultAmountMinor * $periodCount;

        if ($amountMinor < 1) {
            throw ValidationException::withMessages(['amount_minor' => 'The selected plan does not have a valid amount configured.']);
        }

        $this->confirmer->assertReferenceAvailable($organizationId, $reference);

        $paidAt = isset($data['paid_at']) ? CarbonImmutable::parse((string) $data['paid_at']) : CarbonImmutable::now();

        return DB::transaction(fn (): BillingManualPayment => $this->confirmer->confirm(new BillingManualPayment([
            'organization_id' => $organizationId,
            'receipt_number' => 'MAN-'.now()->format('Ymd').'-'.Str::upper(Str::random(10)),
            'method' => (string) $data['method'],
            'reference' => $reference,
            'plan_key' => $planKey,
            'billing_interval' => $interval,
            'period_count' => $periodCount,
            'amount_minor' => $amountMinor,
            'currency' => strtoupper((string) data_get($plan, 'display.currency', 'USD')),
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]), $admin, $paidAt));
    }
}
