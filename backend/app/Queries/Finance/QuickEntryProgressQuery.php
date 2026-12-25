<?php

namespace App\Queries\Finance;

use App\Models\CashMovement;
use App\Models\FinancePartnerEntry;
use App\Models\FinanceSavingsEntry;
use App\Models\FinancialDocument;
use App\Models\ProductionRun;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Services\Finance\PartnerCashEntries;
use App\Services\Finance\PettyExpenseCategories;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Where the user stopped entering paper records: for each entry type the last
 * date and reference, and how many records exist on each day since a date.
 */
class QuickEntryProgressQuery
{
    /**
     * @return array<string, array{last: ?string, ref: ?string, days: mixed}>
     */
    public function since(string $from, bool $includesCash): array
    {
        $result = [];

        foreach ($this->sources($includesCash) as $type => [$query, $dateColumn, $refColumn]) {
            $days = (clone $query)
                ->whereDate($dateColumn, '>=', $from)
                ->selectRaw("DATE({$dateColumn}) as day, COUNT(*) as total")
                ->groupBy('day')
                ->pluck('total', 'day');

            $latest = (clone $query)->orderByDesc($dateColumn)->orderByDesc('id')->first();

            $result[$type] = [
                'last' => $latest ? substr((string) $latest->getRawOriginal($dateColumn), 0, 10) : null,
                'ref' => $latest ? (string) $latest->{$refColumn} : null,
                'days' => $days->map(fn ($count): int => (int) $count),
            ];
        }

        $attendance = DB::table('staff_attendances')->whereIn('staff_member_id', StaffMember::query()->select('id'));

        $result['attendance'] = [
            'last' => ($last = (clone $attendance)->max('occurred_on')) ? substr((string) $last, 0, 10) : null,
            'ref' => null,
            'days' => (clone $attendance)
                ->whereDate('occurred_on', '>=', $from)
                ->selectRaw('DATE(occurred_on) as day, COUNT(*) as total')
                ->groupBy('day')
                ->pluck('total', 'day')
                ->map(fn ($count): int => (int) $count),
        ];

        return $result;
    }

    /**
     * @return array<string, array{0: Builder, 1: string, 2: string}> query, date column, reference column per entry type
     */
    private function sources(bool $includesCash): array
    {
        $docs = fn (string $kind, bool $misc) => FinancialDocument::query()
            ->where('kind', $kind)
            ->where('is_misc_sale', $misc)
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid']);
        $cash = fn (string $direction, string $category) => CashMovement::query()
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where('direction', $direction)
            ->where('category', $category);

        $petty = CashMovement::query()
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where('direction', 'outgoing')
            ->whereNull('party_id')
            ->whereIn('category', PettyExpenseCategories::ALL);

        $sources = [
            'sale' => [$docs('sale_invoice', false), 'issue_date', 'number'],
            'purchase' => [$docs('purchase_invoice', false), 'issue_date', 'number'],
            'misc' => [$docs('sale_invoice', true), 'issue_date', 'number'],
            'receipt' => [$cash('incoming', 'customer_receipt'), 'movement_date', 'number'],
            'payment' => [$cash('outgoing', 'supplier_payment'), 'movement_date', 'number'],
            'petty' => [$petty, 'movement_date', 'number'],
            'prod' => [ProductionRun::query()->whereIn('status', ['posted', 'draft', 'partially_reversed']), 'occurred_on', 'run_number'],
            'staff' => [StaffEntry::query()->where('kind', '!=', 'terms'), 'occurred_on', 'kind'],
        ];

        if ($includesCash) {
            $sources['partner'] = [FinancePartnerEntry::query()->whereNull('voided_at')->whereIn('kind', [...PartnerCashEntries::INCOMING, ...PartnerCashEntries::OUTGOING]), 'occurred_on', 'kind'];
            $sources['savings'] = [FinanceSavingsEntry::query()->whereNull('voided_at'), 'occurred_on', 'kind'];
            $sources['cheque_return'] = [CashMovement::query()->where('method', 'check')->where('status', 'posted')->whereNull('reversal_of_id')->where('check_status', 'bounced')->whereNotNull('check_returned_on'), 'check_returned_on', 'number'];
            $sources['tax'] = [CashMovement::query()->where('direction', 'outgoing')->where('status', 'posted')->whereNull('reversal_of_id')->whereIn('category', ['tax_payment', 'government_fee']), 'movement_date', 'number'];
        }

        return $sources;
    }
}
