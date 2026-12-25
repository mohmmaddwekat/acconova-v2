<?php

namespace App\Actions\Finance;

use App\Models\User;
use App\Services\Finance\AutoAllocationService;
use App\Services\Finance\FinanceAuthorization;

class ApplyAutoAllocation
{
    public function __construct(private AutoAllocationService $service) {}

    /**
     * Allocate cash movements to open invoices. The caller must also be allowed to
     * receive cash when sales are allocated and to pay when purchases are.
     *
     * @param  array<string, mixed>  $data  validated movement_ids, kind and continue_newer
     * @return array<string, mixed> what was applied
     */
    public function execute(User $user, array $data): array
    {
        $plan = $this->service->plan(
            $data['movement_ids'] ?? null,
            $data['kind'] ?? null,
            (bool) ($data['continue_newer'] ?? false),
        );

        $kinds = collect($plan)
            ->filter(fn (array $result): bool => $result['lines'] !== [])
            ->pluck('movement.kind')
            ->unique();

        if ($kinds->contains('sale')) {
            FinanceAuthorization::authorize($user, 'finance.cash.receive');
        }

        if ($kinds->contains('purchase')) {
            FinanceAuthorization::authorize($user, 'finance.cash.pay');
        }

        return $this->service->apply($plan, $user->id);
    }
}
