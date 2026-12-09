<?php

namespace App\Services\Finance;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SavingsCashEntries
{
    public static function query(int $organization, string $currency): Builder
    {
        return DB::table('finance_savings_entries as se')
            ->where('se.organization_id', $organization)
            ->where('se.currency', $currency)
            ->whereNull('se.voided_at')
            ->whereIn('se.kind', ['contribution', 'payout']);
    }

    public static function incomingSql(): string
    {
        return "case when se.kind = 'payout' then se.amount else 0 end";
    }

    public static function outgoingSql(): string
    {
        return "case when se.kind = 'contribution' then se.amount else 0 end";
    }
}
