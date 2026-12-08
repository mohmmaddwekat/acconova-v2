<?php

namespace App\Services\Finance;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class PartnerCashEntries
{
    public const INCOMING = ['capital_deposit', 'draw_return'];

    public const OUTGOING = ['capital_return', 'profit_payment', 'draw'];

    public static function query(int $organization, string $currency): Builder
    {
        return DB::table('finance_partner_entries as pe')
            ->where('pe.organization_id', $organization)
            ->where('pe.currency', $currency)
            ->whereNull('pe.voided_at')
            ->whereIn('pe.kind', [...self::INCOMING, ...self::OUTGOING]);
    }

    public static function incomingSql(): string
    {
        return "case when pe.kind in ('capital_deposit', 'draw_return') then pe.amount else 0 end";
    }

    public static function outgoingSql(): string
    {
        return "case when pe.kind in ('capital_return', 'profit_payment', 'draw') then pe.amount else 0 end";
    }
}
