<?php

namespace App\Services\Finance;

use App\Models\CashAllocation;
use App\Models\FinancialDocument;
use App\Models\Party;
use App\Models\PartyAdjustment;
use App\Services\Finance\Documents\FinanceDocumentCorrections;
use App\Services\Finance\Documents\FinanceDocumentGuards;
use App\Services\Finance\Documents\FinanceDocumentLineWriter;
use App\Services\Finance\Documents\FinanceDocumentTotals;
use App\Services\Finance\Documents\FinanceDocumentWarnings;
use App\Services\Parties\PartyOffsetService;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceDocumentService
{
    /** Invoice statuses that may be deleted outright. */
    public const DELETABLE_STATUSES = ['draft', 'voided', 'superseded'];

    public function __construct(
        private readonly FinanceNumberService $numbers,
        private readonly FinanceAuditService $audit,
        private readonly FinanceInventoryService $inventory,
        private readonly AccountingPeriodService $periods,
    ) {}

    public function createDraft(array $data, int $actorId): FinancialDocument
    {
        return DB::transaction(function () use ($data, $actorId): FinancialDocument {
            $kind = $data['kind'];
            app(FinanceDocumentGuards::class)->assertPartyRole((int) $data['party_id'], $kind);
            if (! ($data['is_misc_sale'] ?? false)) {
                app(FinanceDocumentGuards::class)->assertNoSameDayInvoice($kind, (int) $data['party_id'], (string) $data['issue_date']);
            }

            app(FinanceDocumentGuards::class)->assertHeaderReferences($data);

            $document = FinancialDocument::create([
                ...$this->headerPayload($data),
                'number' => $this->numbers->next(
                    $kind === 'sale_invoice' ? 'sales_invoice' : 'purchase_invoice',
                    $kind === 'sale_invoice'
                        ? (string) (app(TenantContext::class)->organization()->preferences['invoice_prefix'] ?? 'SAL')
                        : (string) (app(TenantContext::class)->organization()->preferences['purchase_prefix'] ?? 'PUR'),
                ),
                'revision' => 1,
                'status' => 'draft',
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);

            $document->root_document_id = $document->id;
            $document->save();

            app(FinanceDocumentGuards::class)->recordExchangeRateHistory(
                $document,
                $actorId,
                'draft_created',
            );

            app(FinanceDocumentLineWriter::class)->syncLines($document, $data['lines']);
            app(FinanceDocumentTotals::class)->applyDocumentDiscount($document);
            app(FinanceDocumentTotals::class)->recalculateTotals($document, (string) ($data['shipping_total'] ?? '0'));

            $this->audit->record(
                $document,
                'draft_created',
                $actorId,
                null,
                null,
                $this->snapshot($document),
            );

            return $document->fresh($this->relations());
        }, 3);
    }

    public function updateDraft(FinancialDocument $document, array $data, int $actorId): FinancialDocument
    {
        return DB::transaction(function () use ($document, $data, $actorId): FinancialDocument {
            $locked = FinancialDocument::query()->lockForUpdate()->findOrFail($document->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => ['Issued financial documents are immutable. Start a correction instead.'],
                ]);
            }

            $before = $this->snapshot($locked);
            $previousCurrency =
                (string) $locked->currency;
            $previousExchangeRate =
                (string) $locked->exchange_rate;
            $kind = $locked->kind;
            app(FinanceDocumentGuards::class)->assertPartyRole((int) $data['party_id'], $kind);
            if (! $locked->is_misc_sale) {
                app(FinanceDocumentGuards::class)->assertNoSameDayInvoice($kind, (int) $data['party_id'], (string) $data['issue_date'], $locked);
            }

            app(FinanceDocumentGuards::class)->assertHeaderReferences($data);

            $locked->fill([
                ...$this->headerPayload($data),
                'kind' => $kind,
                'updated_by' => $actorId,
            ]);
            $locked->save();

            if (
                $previousCurrency
                    !== (string) $locked->currency
                || $previousExchangeRate
                    !== (string) $locked->exchange_rate
            ) {
                app(FinanceDocumentGuards::class)->recordExchangeRateHistory(
                    $locked,
                    $actorId,
                    'draft_updated',
                );
            }

            app(FinanceDocumentLineWriter::class)->syncLines($locked, $data['lines']);
            app(FinanceDocumentTotals::class)->applyDocumentDiscount($locked);
            app(FinanceDocumentTotals::class)->recalculateTotals($locked, (string) ($data['shipping_total'] ?? '0'));

            $this->audit->record(
                $locked,
                'draft_updated',
                $actorId,
                null,
                $before,
                $this->snapshot($locked),
            );

            return $locked->fresh($this->relations());
        }, 3);
    }

    /**
     * Delete a draft, a voided invoice, or an invoice already replaced by a correction.
     * Active issued invoices must be voided or corrected first.
     */
    public function deleteDocument(FinancialDocument $document, int $actorId): void
    {
        DB::transaction(function () use ($document, $actorId): void {
            $locked = FinancialDocument::query()
                ->with(['lines', 'allocations'])
                ->lockForUpdate()
                ->findOrFail($document->id);

            if (! in_array($locked->status, self::DELETABLE_STATUSES, true)) {
                throw ValidationException::withMessages([
                    'status' => [$this->message(
                        'لا يمكن حذف فاتورة فعّالة. ألغِ الفاتورة أو صحّحها أولاً، ثم احذف الملغاة أو المستبدلة.',
                        'Active invoices cannot be deleted. Void or correct the invoice first, then delete the voided or replaced copy.',
                    )],
                ]);
            }

            if ($locked->allocations->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'payments' => [$this->message(
                        'هذه الفاتورة مرتبطة بدفعات. افصل الدفعات عنها قبل الحذف.',
                        'Remove linked payment allocations before deleting this invoice.',
                    )],
                ]);
            }

            if (DB::table('return_requests')->where('financial_document_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'returns' => [$this->message(
                        'هذه الفاتورة مرتبطة بطلب إرجاع، لذلك لا يمكن حذفها.',
                        'This invoice has a return request, so it cannot be deleted.',
                    )],
                ]);
            }

            $snapshot = $this->snapshot($locked);

            $this->audit->record(
                $locked,
                $locked->isDraft() ? 'draft_deleted' : 'deleted',
                $actorId,
                $locked->isDraft() ? 'Draft deleted before issue' : 'Deleted '.$locked->status.' invoice',
                $snapshot,
                null,
            );

            $locked->lines()->delete();
            $locked->delete();
        }, 3);
    }

    public function issue(
        FinancialDocument $document,
        int $actorId,
        bool $acknowledgeWarnings,
    ): FinancialDocument {
        return DB::transaction(function () use ($document, $actorId, $acknowledgeWarnings): FinancialDocument {
            $locked = FinancialDocument::query()
                ->with('lines')
                ->lockForUpdate()
                ->findOrFail($document->id);

            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => ['Only draft documents can be issued.'],
                ]);
            }

            $this->periods->assertOpen($locked->issue_date);

            if ($locked->lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'lines' => ['At least one invoice line is required.'],
                ]);
            }

            if (! $locked->is_misc_sale) {
                app(FinanceDocumentGuards::class)->assertNoSameDayInvoice(
                    $locked->kind,
                    (int) $locked->party_id,
                    $locked->issue_date->format('Y-m-d'),
                    $locked,
                );
            }

            app(FinanceDocumentTotals::class)->ensureTaxSnapshots($locked);

            if ($locked->isSale()) {
                /*
                 * Refresh cost snapshots at issue time so profitability does
                 * not drift later when the catalog cost changes. This is a
                 * reporting snapshot only; it does not change accounting or
                 * inventory valuation entries.
                 */
                $locked->load('lines.product');

                foreach ($locked->lines as $line) {
                    if (! $line->product) {
                        continue;
                    }

                    $line->cost_price_snapshot =
                        $line->product->cost_price;
                    $line->save();
                }
            }

            $warnings = $this->warnings($locked);

            if ($warnings !== [] && ! $acknowledgeWarnings) {
                throw ValidationException::withMessages([
                    'warnings' => $warnings,
                ]);
            }

            $previous = null;

            if ($locked->corrected_from_id) {
                $previous = FinancialDocument::query()
                    ->with('lines')
                    ->lockForUpdate()
                    ->findOrFail($locked->corrected_from_id);

                if (! in_array($previous->status, ['issued', 'partially_paid', 'paid', 'overpaid'], true)) {
                    throw ValidationException::withMessages([
                        'correction' => ['The source document can no longer be corrected.'],
                    ]);
                }
            }

            $this->inventory->applyDocumentDelta(
                $previous,
                $locked,
                $actorId,
                $locked->id,
            );

            if ($previous) {
                CashAllocation::query()
                    ->where('financial_document_id', $previous->id)
                    ->update([
                        'financial_document_id' => $locked->id,
                    ]);

                PartyAdjustment::query()
                    ->where('financial_document_id', $previous->id)
                    ->update([
                        'financial_document_id' => $locked->id,
                    ]);

                $previous->status = 'superseded';
                $previous->updated_by = $actorId;
                $previous->save();

                $this->audit->record(
                    $previous,
                    'superseded',
                    $actorId,
                    $locked->correction_reason,
                    null,
                    ['replacement_document_id' => $locked->id],
                );
            }

            $before = $this->snapshot($locked);
            $locked->status = 'issued';
            $locked->issued_at = now();
            $locked->warning_acknowledged_at = $warnings !== [] ? now() : null;
            $locked->updated_by = $actorId;
            $locked->save();

            $this->recalculatePaymentState($locked);

            app(FinanceDocumentLineWriter::class)->syncCustomerPrices($locked);

            $this->offsetAgainstTheOtherSide($locked, $actorId);

            $this->audit->record(
                $locked,
                $previous ? 'correction_issued' : 'issued',
                $actorId,
                $locked->correction_reason,
                $before,
                $this->snapshot($locked),
            );

            return $locked->fresh($this->relations());
        }, 3);
    }

    /**
     * A party that is both a customer and a supplier: what it owes us on sales
     * and what we owe it on purchases cancel each other automatically, oldest
     * invoices first and with no cash moving. Switch it off per workspace with
     * the "auto_party_offset" preference set to false.
     */
    private function offsetAgainstTheOtherSide(FinancialDocument $document, int $actorId): void
    {
        if ($document->is_misc_sale || ! $document->party_id || ! in_array($document->kind, ['sale_invoice', 'purchase_invoice'], true)) {
            return;
        }

        $preferences = app(TenantContext::class)->organization()->preferences ?? [];

        if (($preferences['auto_party_offset'] ?? true) === false) {
            return;
        }

        $party = Party::query()->with('roles')->find($document->party_id);

        if (! $party) {
            return;
        }

        $roles = $party->roles
            ->map(fn ($role): string => $role->role instanceof \BackedEnum ? $role->role->value : (string) $role->role)
            ->all();

        if (! in_array('customer', $roles, true) || ! in_array('supplier', $roles, true)) {
            return;
        }

        $offsets = app(PartyOffsetService::class);

        if ($offsets->plan($party)['pairs'] === []) {
            return;
        }

        $offsets->apply(
            $party,
            null,
            null,
            'مقاصة تلقائية عند إصدار '.$document->number,
            $actorId,
            null,
            false,
        );
    }

    public function startCorrection(
        FinancialDocument $document,
        string $reason,
        int $actorId,
    ): FinancialDocument {
        return app(FinanceDocumentCorrections::class)->startCorrection($document, $reason, $actorId);
    }

    public function void(FinancialDocument $document, string $reason, int $actorId): FinancialDocument
    {
        return app(FinanceDocumentCorrections::class)->void($document, $reason, $actorId);
    }

    public function recalculatePaymentState(FinancialDocument $document): void
    {
        if (in_array($document->status, ['draft', 'superseded', 'voided'], true)) {
            return;
        }

        $paid = (float) CashAllocation::query()
            ->where('financial_document_id', $document->id)
            ->whereHas('movement', function ($query): void {
                $query
                    ->where('status', 'posted')
                    ->where(function ($movement): void {
                        $movement
                            ->where('method', '!=', 'check')
                            ->orWhereNull('check_status')
                            ->orWhereNotIn('check_status', ['bounced', 'cancelled']);
                    });
            })
            ->sum('amount');

        $paid += (float) PartyAdjustment::query()
            ->where('financial_document_id', $document->id)
            ->where('status', PartyAdjustment::STATUS_POSTED)
            ->sum('amount');

        $paid = round($paid, 4);
        $total = round((float) $document->total, 4);
        $balance = max($total - $paid, 0);
        $credit = max($paid - $total, 0);

        $document->paid_total = number_format($paid, 4, '.', '');
        $document->balance_due = number_format($balance, 4, '.', '');
        $document->credit_total = number_format($credit, 4, '.', '');

        if ($paid <= 0) {
            $document->status = 'issued';
        } elseif ($paid < $total) {
            $document->status = 'partially_paid';
        } elseif ($paid > $total) {
            $document->status = 'overpaid';
        } else {
            $document->status = 'paid';
        }

        $document->save();
    }

    /** @return list<string> */
    public function warnings(FinancialDocument $document): array
    {
        return app(FinanceDocumentWarnings::class)->warnings($document);
    }

    private function message(string $arabic, string $english): string
    {
        return app(FinanceDocumentCorrections::class)->message($arabic, $english);
    }

    /** @return array<string, mixed> */
    private function headerPayload(array $data): array
    {
        return [
            'party_id' => $data['party_id'],
            'warehouse_id' => $data['warehouse_id'] ?? null,
            'department_id' => $data['department_id'] ?? null,
            'kind' => $data['kind'],
            'external_number' => $data['external_number'] ?? null,
            'seller_tax_snapshot' => $data['seller_tax_snapshot'] ?? null,
            'buyer_tax_snapshot' => $data['buyer_tax_snapshot'] ?? null,
            'issue_date' => $data['issue_date'],
            'due_date' => $data['due_date'] ?? null,
            'activity_type' => $data['activity_type'] ?? null,
            'market_type' => $data['market_type'] ?? null,
            'branch_label' => $data['branch_label'] ?? null,
            'currency' => $data['currency'],
            'exchange_rate' => $data['exchange_rate'] ?? '1',
            'payment_terms' => $data['payment_terms'] ?? null,
            'notes' => $data['notes'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
            ...(array_key_exists('is_misc_sale', $data) ? ['is_misc_sale' => (bool) $data['is_misc_sale']] : []),
            'document_discount_type' => in_array($data['document_discount_type'] ?? 'percent', ['percent', 'fixed'], true)
                ? ($data['document_discount_type'] ?? 'percent')
                : 'percent',
            'document_discount_value' => number_format(max((float) ($data['document_discount_value'] ?? 0), 0), 4, '.', ''),
        ];
    }

    /** @return array<int, string> */
    private function relations(): array
    {
        return app(FinanceDocumentCorrections::class)->relations();
    }

    private function snapshot(FinancialDocument $document): array
    {
        return app(FinanceDocumentCorrections::class)->snapshot($document);
    }
}
