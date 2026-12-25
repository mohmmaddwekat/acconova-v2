<?php

namespace App\Queries\Finance;

use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Services\Finance\FinanceArchiveService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Invoice lists, detail loading and the open credits that can settle one.
 */
class FinanceDocumentQuery
{
    private const SORT_COLUMNS = [
        'number' => 'number',
        'issue_date' => 'issue_date',
        'due_date' => 'due_date',
        'total' => 'total',
        'paid' => 'paid_total',
        'outstanding' => 'balance_due',
        'status' => 'status',
    ];

    /**
     * @param  array<string, mixed>  $data  validated list filters
     * @param  array{misc: bool, exclude_drafts: bool, overdue_only: bool, open_only: bool}  $flags
     * @return Builder<FinancialDocument>
     */
    public function filtered(array $data, array $flags): Builder
    {
        return FinancialDocument::query()
            ->with('party:id,name,company_name')
            ->where('kind', $data['kind'])
            /* Walk-in (متفرقات) sales live on their own page, not in the normal invoice list. */
            ->where('is_misc_sale', $flags['misc'])
            ->when(
                $data['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status),
                /* Replaced and voided invoices live in the finance archive, not the normal list. */
                fn ($query) => $query->whereNotIn('status', FinanceArchiveService::ARCHIVED_DOCUMENT_STATUSES),
            )
            ->when($flags['exclude_drafts'], fn ($query) => $query->where('status', '!=', 'draft'))
            ->when($flags['overdue_only'], fn ($query) => $query
                ->whereIn('status', ['issued', 'partially_paid'])
                ->whereDate('due_date', '<', today()))
            ->when($data['party_id'] ?? null, fn ($query, $partyId) => $query->where('party_id', $partyId))
            ->when(isset($data['min_total']), fn ($query) => $query->where('total', '>=', $data['min_total']))
            ->when(isset($data['max_total']), fn ($query) => $query->where('total', '<=', $data['max_total']))
            ->when($data['due_after'] ?? null, fn ($query, $date) => $query->whereDate('due_date', '>=', $date))
            ->when($data['due_before'] ?? null, fn ($query, $date) => $query->whereDate('due_date', '<=', $date))
            ->when($data['date_from'] ?? null, fn ($query, $date) => $query->whereDate('issue_date', '>=', $date))
            ->when($data['date_to'] ?? null, fn ($query, $date) => $query->whereDate('issue_date', '<=', $date))
            ->when($data['search'] ?? null, function ($query, $search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner
                        ->where('number', 'like', '%'.$search.'%')
                        ->orWhere('external_number', 'like', '%'.$search.'%')
                        ->orWhereHas('party', fn ($party) => $party
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('company_name', 'like', '%'.$search.'%'));
                });
            })
            ->when(
                $flags['open_only'],
                /* Payable invoices only, oldest due first, so cash can be allocated first-in first-out. */
                fn ($query) => $query
                    ->whereIn('status', ['issued', 'partially_paid', 'overpaid', 'paid'])
                    ->where('balance_due', '>', 0)
                    ->orderByRaw('COALESCE(due_date, issue_date) asc')
                    ->orderBy('issue_date')
                    ->orderBy('id'),
                fn ($query) => $this->applySort($query, $data['sort'] ?? null, $data['sort_direction'] ?? 'asc'),
            );
    }

    /**
     * The columns the list totals are computed from.
     *
     * @param  Builder<FinancialDocument>  $filtered
     * @return Collection<int, FinancialDocument>
     */
    public function summaryRows(Builder $filtered): Collection
    {
        return (clone $filtered)->get(['status', 'total', 'paid_total', 'balance_due', 'due_date', 'currency']);
    }

    /**
     * @param  Builder<FinancialDocument>  $query
     * @return Builder<FinancialDocument>
     */
    private function applySort(Builder $query, ?string $sort, string $direction): Builder
    {
        if ($sort === 'party') {
            $query->orderByRaw('(select coalesce(nullif(parties.company_name, ""), parties.name) from parties where parties.id = financial_documents.party_id) '.($direction === 'desc' ? 'desc' : 'asc'));
        } elseif ($sort !== null && isset(self::SORT_COLUMNS[$sort])) {
            $query->orderBy(self::SORT_COLUMNS[$sort], $direction);
        } else {
            return $query->latest('issue_date')->latest('id');
        }

        return $query->orderByDesc('id');
    }

    public function loadDetail(FinancialDocument $document): FinancialDocument
    {
        return $document->load([
            'party.roles',
            'warehouse',
            'department',
            'lines.product',
            'lines.warehouse',
            'lines.taxRule',
            'allocations.movement',
        ]);
    }

    /**
     * Posted receipts (sale) or payments (purchase) of the invoice's party
     * that still have an unallocated balance, newest first.
     *
     * @return Collection<int, CashMovement> each with allocated_amount and available_amount set
     */
    public function availableCredits(FinancialDocument $document): Collection
    {
        if (! $document->party_id || ! in_array($document->status, ['issued', 'partially_paid'], true)) {
            return collect();
        }

        return CashMovement::query()
            ->with('allocations:id,cash_movement_id,financial_document_id,amount')
            ->where('party_id', $document->party_id)
            ->where('direction', $document->isSale() ? 'incoming' : 'outgoing')
            ->where('category', $document->isSale() ? 'customer_receipt' : 'supplier_payment')
            ->where('currency', $document->currency)
            ->where('status', 'posted')
            ->whereNull('reversal_of_id')
            ->where(function ($query): void {
                $query
                    ->where('method', '!=', 'check')
                    ->orWhereNull('check_status')
                    ->orWhereNotIn('check_status', ['bounced', 'cancelled']);
            })
            ->latest('movement_date')
            ->latest('id')
            ->limit(100)
            ->get()
            ->each(function (CashMovement $movement): void {
                $allocated = (float) $movement->allocations->sum(fn ($allocation): float => (float) $allocation->amount);

                $movement->setAttribute('allocated_amount', $allocated);
                $movement->setAttribute('available_amount', max((float) $movement->amount - $allocated, 0));
            })
            ->filter(fn (CashMovement $movement): bool => $movement->getAttribute('available_amount') > 0.00005)
            ->values();
    }
}
