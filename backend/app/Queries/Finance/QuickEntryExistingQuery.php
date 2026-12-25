<?php

namespace App\Queries\Finance;

use App\Http\Controllers\Staff\StaffController;
use App\Models\CashMovement;
use App\Models\FinancePartnerEntry;
use App\Models\FinanceSavingsEntry;
use App\Models\FinancialDocument;
use App\Models\ProductionRun;
use App\Models\StaffEntry;
use App\Models\StaffMember;
use App\Models\User;
use App\Services\Finance\FinanceAuthorization;
use App\Services\Finance\PettyExpenseCategories;
use App\Support\ProductionRunAccess;
use Illuminate\Support\Facades\DB;

/**
 * What the system already holds for one party (or the day's walk-in sales,
 * production, staff...) on one date, so the quick entry page can warn before
 * the same record is typed in twice. Checks the permission of each entry type.
 */
class QuickEntryExistingQuery
{
    /**
     * @param  array<string, mixed>  $data  validated type, date and subject ids
     * @return list<array<string, mixed>>
     */
    public function for(array $data, User $user): array
    {
        return match ($data['type']) {
            'partner', 'savings', 'tax' => $this->financeEntries($data, $user),
            'petty', 'prod', 'staff', 'attendance' => $this->other($data, $user),
            'receipt', 'payment' => $this->receiptsOrPayments($data, $user),
            default => $this->documents($data, $user),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function financeEntries(array $data, User $user): array
    {
        FinanceAuthorization::authorize($user, 'finance.cash.view');
        FinanceAuthorization::authorize($user, 'finance.cash.pay');

        $rows = match ($data['type']) {
            'tax' => CashMovement::query()->where('direction', 'outgoing')->whereIn('status', ['posted', 'draft'])
                ->whereNull('reversal_of_id')->whereIn('category', ['tax_payment', 'government_fee'])
                ->where('government_obligation_id', $data['party_id'] ?? null)->whereDate('movement_date', $data['date'])->get(),
            'partner' => FinancePartnerEntry::query()->whereNull('voided_at')
                ->where('partner_id', $data['party_id'] ?? null)->whereDate('occurred_on', $data['date'])->get(),
            default => FinanceSavingsEntry::query()->whereNull('voided_at')
                ->where('group_id', $data['party_id'] ?? null)->whereDate('occurred_on', $data['date'])->get(),
        };

        return $rows->map(fn ($row): array => [
            'number' => $row->number ?? ('#'.$row->id),
            'amount' => (string) $row->amount,
            'method' => $row->method,
            'check_number' => $row->check_number ?? null,
            'label' => $row->kind ?? $row->category ?? null,
            'lines' => [],
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function receiptsOrPayments(array $data, User $user): array
    {
        $incoming = $data['type'] === 'receipt';

        abort_unless(FinanceAuthorization::allows($user, $incoming ? 'finance.cash.receive' : 'finance.cash.pay'), 403);

        return CashMovement::query()
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where('direction', $incoming ? 'incoming' : 'outgoing')
            ->where('category', $incoming ? 'customer_receipt' : 'supplier_payment')
            ->where('party_id', $data['party_id'])
            ->whereDate('movement_date', $data['date'])
            ->orderBy('id')
            ->get()
            ->map(fn (CashMovement $movement): array => [
                'number' => $movement->number,
                'amount' => $movement->amount,
                'method' => $movement->method,
                'check_number' => $movement->check_number,
                'lines' => [],
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function documents(array $data, User $user): array
    {
        abort_unless(FinanceAuthorization::allows($user, match ($data['type']) {
            'sale', 'misc' => 'finance.sales.manage',
            default => 'finance.purchases.manage',
        }), 403);

        return FinancialDocument::query()
            ->where('kind', $data['type'] === 'purchase' ? 'purchase_invoice' : 'sale_invoice')
            ->where('is_misc_sale', $data['type'] === 'misc')
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overpaid'])
            ->whereDate('issue_date', $data['date'])
            ->when($data['type'] !== 'misc', fn ($query) => $query->where('party_id', $data['party_id']))
            ->with('lines:id,financial_document_id,description,quantity,unit_price,line_total')
            ->orderBy('id')
            ->get()
            ->map(fn (FinancialDocument $document): array => [
                'number' => $document->number,
                'amount' => $document->total,
                'method' => null,
                'check_number' => null,
                'lines' => $document->lines->map(fn ($line): array => [
                    'name' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'total' => $line->line_total,
                ])->values(),
            ])
            ->values()
            ->all();
    }

    /**
     * Entries already saved for the same day as a petty expense, production run, staff payment or attendance mark.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    private function other(array $data, User $user): array
    {
        $entry = fn (?string $number, string $amount, string $label): array => [
            'number' => $number,
            'amount' => $amount,
            'method' => null,
            'check_number' => null,
            'label' => $label,
            'lines' => [],
        ];

        if ($data['type'] === 'petty') {
            abort_unless(FinanceAuthorization::allows($user, 'finance.cash.pay'), 403);

            return CashMovement::query()
                ->where('status', 'posted')
                ->whereNull('reversal_of_id')
                ->where('direction', 'outgoing')
                ->whereNull('party_id')
                ->whereIn('category', PettyExpenseCategories::ALL)
                ->when(! empty($data['category']), fn ($query) => $query->where('category', $data['category']))
                ->whereDate('movement_date', $data['date'])
                ->orderBy('id')
                ->get()
                ->map(fn (CashMovement $movement): array => $entry($movement->number, (string) $movement->amount, (string) $movement->category))
                ->values()
                ->all();
        }

        if ($data['type'] === 'prod') {
            abort_unless(ProductionRunAccess::canManage($user), 403);

            return ProductionRun::query()
                ->whereIn('status', ['posted', 'draft', 'partially_reversed'])
                ->whereDate('occurred_on', $data['date'])
                ->whereHas('outputs', fn ($query) => $query->where('product_id', $data['product_id']))
                ->with(['outputs' => fn ($query) => $query->where('product_id', $data['product_id'])])
                ->orderBy('id')
                ->get()
                ->map(fn (ProductionRun $run): array => $entry($run->run_number, number_format((float) $run->outputs->sum('quantity'), 4, '.', ''), ''))
                ->values()
                ->all();
        }

        if ($data['type'] === 'staff') {
            abort_unless(StaffController::allowed('staff.pay') || StaffController::allowed('staff.team_pay'), 403);

            return StaffEntry::query()
                ->where('staff_member_id', $data['staff_id'])
                ->where('kind', '!=', 'terms')
                ->whereDate('occurred_on', $data['date'])
                ->orderBy('id')
                ->get()
                ->map(fn (StaffEntry $staffEntry): array => [...$entry(null, (string) $staffEntry->amount, (string) $staffEntry->kind), 'id' => (int) $staffEntry->id, 'source' => 'staff_entry'])
                ->values()
                ->all();
        }

        abort_unless(StaffController::allowed('staff.attendance') || StaffController::allowed('staff.team_attendance'), 403);

        return DB::table('staff_attendances')
            ->whereIn('staff_member_id', StaffMember::query()->where('id', $data['staff_id'])->select('id'))
            ->whereDate('occurred_on', $data['date'])
            ->get()
            ->map(fn ($mark): array => [...$entry(null, (string) $mark->quantity, (string) $mark->status), 'id' => (int) $mark->id, 'source' => 'attendance'])
            ->values()
            ->all();
    }
}
