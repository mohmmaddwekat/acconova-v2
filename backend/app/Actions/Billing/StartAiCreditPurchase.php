<?php

namespace App\Actions\Billing;

use App\Models\Organization;
use App\Models\User;
use App\Services\Billing\AiCreditService;
use App\Services\Billing\BillingAddonService;

class StartAiCreditPurchase
{
    public function __construct(
        private AiCreditService $credits,
        private BillingAddonService $addons,
    ) {}

    /**
     * Request an offline AI credit payment, or start an online checkout.
     *
     * @param  array{amount_minor: int, auto_recharge: bool, threshold_tokens: int}  $data
     * @return array<string, mixed>
     */
    public function execute(Organization $organization, ?User $user, array $data): array
    {
        if ($this->addons->usesManualBilling($organization)) {
            return $this->credits->requestManual($organization, (int) $data['amount_minor'], $user?->id);
        }

        return $this->credits->checkout(
            $organization,
            (int) $data['amount_minor'],
            (bool) $data['auto_recharge'],
            (int) $data['threshold_tokens'],
        );
    }
}
