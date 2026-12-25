<?php

namespace App\Actions\Finance;

use App\Queries\Finance\FinancePartnerQuery;
use App\Services\Finance\FundsWorkspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveFinancePartner
{
    public function __construct(
        private FundsWorkspace $workspace,
        private FinancePartnerQuery $partners,
    ) {}

    /**
     * Add a partner, or change one. Ownership and profit shares of all partners cannot exceed 100%.
     *
     * @param  array<string, mixed>  $data  validated name, ownership_percent and profit_percent
     * @return int the partner id
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?int $partnerId): int
    {
        return DB::transaction(function () use ($partnerId, $data): int {
            $this->workspace->lock();

            if ($partnerId !== null) {
                abort_unless($this->partners->partners()->where('id', $partnerId)->exists(), 404);
            }

            $others = $this->partners->partners()->when($partnerId !== null, fn ($query) => $query->where('id', '!=', $partnerId));

            foreach (['ownership_percent', 'profit_percent'] as $field) {
                if (round((float) (clone $others)->sum($field) + (float) $data[$field], 4) > 100) {
                    throw ValidationException::withMessages([$field => ['Total partner percentages cannot exceed 100%.']]);
                }
            }

            if ($partnerId !== null) {
                $this->partners->partners()->where('id', $partnerId)->update([...$data, 'updated_at' => now()]);

                return $partnerId;
            }

            return DB::table('finance_partners')->insertGetId([...$data, 'organization_id' => $this->workspace->id(), 'created_at' => now(), 'updated_at' => now()]);
        }, 3);
    }
}
