<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * What partners and savings groups share: the workspace id and currency,
 * the finance permission to manage them and a lock that serialises changes.
 */
class FundsWorkspace
{
    public function __construct(private TenantContext $tenant) {}

    public function id(): int
    {
        return (int) $this->tenant->id();
    }

    public function currency(): string
    {
        return strtoupper((string) ($this->tenant->organization()->preferences['currency'] ?? 'ILS'));
    }

    /**
     * Managing needs both receiving and paying cash.
     */
    public static function canManage(User $user): bool
    {
        return FinanceAuthorization::allows($user, 'finance.cash.receive')
            && FinanceAuthorization::allows($user, 'finance.cash.pay');
    }

    /**
     * Serialise concurrent changes to a workspace's funds; call inside a transaction.
     */
    public function lock(): void
    {
        DB::table('organizations')->where('id', $this->id())->lockForUpdate()->first();
    }
}
