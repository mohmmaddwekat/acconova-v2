<?php

namespace App\Actions\Finance;

use App\Models\GovernmentObligation;
use App\Models\User;
use App\Tenancy\TenantContext;

class CreateGovernmentObligation
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Record a tax or government payment that is due. It is always in the workspace currency and starts open.
     *
     * @param  array<string, mixed>  $data  validated obligation input
     */
    public function execute(User $user, array $data): GovernmentObligation
    {
        $data['currency'] = strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));

        return GovernmentObligation::create([
            ...$data,
            'paid_total' => '0',
            'balance_due' => $data['amount'],
            'status' => 'open',
            'created_by' => $user->id,
        ]);
    }
}
