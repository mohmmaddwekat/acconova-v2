<?php

namespace App\Actions\Billing;

use App\Models\Organization;
use App\Models\User;
use App\Services\Billing\BillingAddonService;
use App\Services\Billing\BillingFlowException;

class PurchaseBillingAddon
{
    public function __construct(private BillingAddonService $addons) {}

    /**
     * Request an add-on offline, or buy / resize it on the active subscription.
     *
     * @param  array{addon: string, quantity?: ?int, target_quantity?: ?int}  $data
     * @return array<string, mixed>
     *
     * @throws BillingFlowException when the workspace has no subscription to add to
     */
    public function execute(Organization $organization, ?User $user, array $data): array
    {
        $addon = (string) $data['addon'];

        if ($this->addons->usesManualBilling($organization)) {
            $current = (int) ($this->addons->activeForOrganization((int) $organization->id)[$addon]['quantity'] ?? 0);
            $target = isset($data['target_quantity'])
                ? (int) $data['target_quantity']
                : $current + (int) ($data['quantity'] ?? 1);

            return $this->addons->requestManual($organization, $addon, $target, $user?->id);
        }

        if (! $this->addons->hasSubscription($organization)) {
            throw new BillingFlowException(
                'ADDON_REQUIRES_SUBSCRIPTION',
                'Subscribe to a plan before adding extra seats or storage.',
            );
        }

        return isset($data['target_quantity'])
            ? $this->addons->setQuantity($organization, $addon, (int) $data['target_quantity'])
            : $this->addons->purchase($organization, $addon, (int) ($data['quantity'] ?? 1));
    }
}
