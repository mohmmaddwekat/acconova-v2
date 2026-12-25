<?php

namespace App\Actions\Platform;

use App\Models\BillingManualPayment;
use App\Models\User;
use App\Services\Platform\ManualPaymentConfirmer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ApproveManualPayment
{
    public function __construct(private ManualPaymentConfirmer $confirmer) {}

    /**
     * Approve a customer's pending manual payment request and activate the subscription.
     *
     * @param  array<string, mixed>  $data  validated reference, paid_at and notes
     */
    public function execute(User $admin, BillingManualPayment $payment, array $data): BillingManualPayment
    {
        $reference = array_key_exists('reference', $data) ? trim((string) ($data['reference'] ?? '')) ?: null : $payment->reference;

        $this->confirmer->assertReferenceAvailable((int) $payment->organization_id, $reference, (int) $payment->id);

        $paidAt = isset($data['paid_at']) ? CarbonImmutable::parse((string) $data['paid_at']) : CarbonImmutable::now();

        return DB::transaction(function () use ($admin, $payment, $reference, $paidAt, $data): BillingManualPayment {
            $locked = $this->confirmer->lockPending($payment);

            $locked->forceFill([
                'reference' => $reference,
                'notes' => array_key_exists('notes', $data) ? trim((string) ($data['notes'] ?? '')) ?: null : $locked->notes,
            ]);

            return $this->confirmer->confirm($locked, $admin, $paidAt);
        });
    }
}
