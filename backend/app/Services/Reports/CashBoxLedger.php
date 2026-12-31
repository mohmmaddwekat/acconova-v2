<?php

namespace App\Services\Reports;

use App\Services\Finance\PartnerCashEntries;
use App\Services\Finance\SavingsCashEntries;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Canonical recorded cash movement rows. Allocations and invoices are not additional payments.
 * All consumers use the same tenant, currency, status, date and sign rules.
 */
class CashBoxLedger
{
    public function query(int $organization, string $currency, ?string $start, string $end): Builder
    {
        $movements = RecordedSettlementScope::apply(DB::table('cash_movements as c')
            ->leftJoin('parties as p', fn ($join) => $join->on('p.id', '=', 'c.party_id')->on('p.organization_id', '=', 'c.organization_id'))
            ->where('c.organization_id', $organization)
            ->where('c.currency', $currency)
            ->where('c.status', 'posted')
            ->whereNull('c.reversal_of_id')
            ->when($start, fn ($q) => $q->whereDate('c.movement_date', '>=', $start))
            ->whereDate('c.movement_date', '<=', $end), 'c.')
            ->selectRaw("c.id, date(c.movement_date) as movement_day, 'cash' as source, c.number, coalesce(nullif(p.company_name, ''), p.name, case when c.party_id is null and c.direction = 'outgoing' then nullif(c.cost_center, '') end) as party_name, c.category, c.method, c.notes, case when c.direction = 'incoming' then c.amount else 0 end as incoming, case when c.direction = 'outgoing' then c.amount else 0 end as outgoing");
        $staff = DB::table('staff_entries as s')
            ->join('staff_members as m', 'm.id', '=', 's.staff_member_id')
            ->where('s.organization_id', $organization)
            ->where('m.organization_id', $organization)
            ->where('m.currency', $currency)
            ->whereNull('s.deleted_at')
            ->whereIn('s.kind', ['payment', 'advance'])
            ->when($start, fn ($q) => $q->whereDate('s.occurred_on', '>=', $start))
            ->whereDate('s.occurred_on', '<=', $end)
            ->selectRaw("s.id, date(s.occurred_on) as movement_day, 'staff' as source, null as number, m.name as party_name, 'staff_disbursement' as category, 'staff_unspecified' as method, null as notes, 0 as incoming, -s.amount as outgoing");

        $partners = PartnerCashEntries::query((int) $organization, $currency)
            ->leftJoin('finance_partners as fp', fn ($join) => $join->on('fp.id', '=', 'pe.partner_id')->on('fp.organization_id', '=', 'pe.organization_id'))
            ->when($start, fn ($q) => $q->whereDate('pe.occurred_on', '>=', $start))
            ->whereDate('pe.occurred_on', '<=', $end)
            ->selectRaw("pe.id, date(pe.occurred_on) as movement_day, 'partner' as source, null as number, fp.name as party_name, case pe.kind when 'capital_deposit' then 'partner_capital_deposit' when 'capital_return' then 'partner_capital_return' when 'profit_payment' then 'partner_profit_payment' when 'draw_return' then 'partner_draw_return' else 'partner_draw' end as category, pe.method, pe.notes, ".PartnerCashEntries::incomingSql().' as incoming, '.PartnerCashEntries::outgoingSql().' as outgoing');

        $savings = SavingsCashEntries::query((int) $organization, $currency)
            ->leftJoin('finance_savings_groups as sg', fn ($join) => $join->on('sg.id', '=', 'se.group_id')->on('sg.organization_id', '=', 'se.organization_id'))
            ->when($start, fn ($q) => $q->whereDate('se.occurred_on', '>=', $start))
            ->whereDate('se.occurred_on', '<=', $end)
            ->selectRaw("se.id, date(se.occurred_on) as movement_day, 'savings' as source, null as number, sg.name as party_name, case se.kind when 'contribution' then 'savings_contribution' else 'savings_payout' end as category, se.method, se.notes, ".SavingsCashEntries::incomingSql().' as incoming, '.SavingsCashEntries::outgoingSql().' as outgoing');

        return DB::query()->fromSub($movements->unionAll($staff)->unionAll($partners)->unionAll($savings), 'movements');
    }
}
