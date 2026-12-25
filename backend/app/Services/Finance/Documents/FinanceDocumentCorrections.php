<?php

namespace App\Services\Finance\Documents;

use App\Models\CashAllocation;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Party;
use App\Services\Finance\AccountingPeriodService;
use App\Services\Finance\FinanceAuditService;
use App\Services\Finance\FinanceInventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrections and voiding of issued finance documents.
 */
class FinanceDocumentCorrections
{
    public function startCorrection(
        FinancialDocument $document,
        string $reason,
        int $actorId,
    ): FinancialDocument {
        return DB::transaction(function () use ($document, $reason, $actorId): FinancialDocument {
            $locked = FinancialDocument::query()
                ->with('lines')
                ->lockForUpdate()
                ->findOrFail($document->id);

            if (! in_array($locked->status, ['issued', 'partially_paid', 'paid', 'overpaid'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Only active issued documents can be corrected.'],
                ]);
            }

            $existing = FinancialDocument::query()
                ->where('corrected_from_id', $locked->id)
                ->where('status', 'draft')
                ->first();

            if ($existing) {
                return $existing->fresh($this->relations());
            }

            $revision = (int) $locked->revision + 1;
            $root = FinancialDocument::query()->findOrFail($locked->root_document_id ?: $locked->id);

            $replacement = FinancialDocument::create([
                'root_document_id' => $root->id,
                'corrected_from_id' => $locked->id,
                'party_id' => $locked->party_id,
                'warehouse_id' => $locked->warehouse_id,
                'department_id' => $locked->department_id,
                'kind' => $locked->kind,
                'number' => $root->number.'-R'.$revision,
                'external_number' => $locked->external_number,
                'seller_tax_snapshot' => $locked->seller_tax_snapshot,
                'buyer_tax_snapshot' => $locked->buyer_tax_snapshot,
                'revision' => $revision,
                'status' => 'draft',
                'issue_date' => $locked->issue_date?->format('Y-m-d') ?? now()->toDateString(),
                'due_date' => $locked->due_date?->format('Y-m-d'),
                'activity_type' => $locked->activity_type,
                'market_type' => $locked->market_type,
                'branch_label' => $locked->branch_label,
                'currency' => $locked->currency,
                'exchange_rate' => $locked->exchange_rate,
                'subtotal' => $locked->subtotal,
                'discount_total' => $locked->discount_total,
                'tax_total' => $locked->tax_total,
                'shipping_total' => $locked->shipping_total,
                'total' => $locked->total,
                'paid_total' => '0',
                'balance_due' => $locked->total,
                'credit_total' => '0',
                'payment_terms' => $locked->payment_terms,
                'notes' => $locked->notes,
                'internal_notes' => $locked->internal_notes,
                'correction_reason' => $reason,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ]);

            foreach ($locked->lines as $line) {
                FinancialDocumentLine::create([
                    'financial_document_id' => $replacement->id,
                    'product_id' => $line->product_id,
                    'warehouse_id' => $line->warehouse_id,
                    'tax_rule_id' => $line->tax_rule_id,
                    'position' => $line->position,
                    'description' => $line->description,
                    'sku_snapshot' => $line->sku_snapshot,
                    'unit_snapshot' => $line->unit_snapshot,
                    'quantity' => $line->quantity,
                    'unit_price' => $line->unit_price,
                    'cost_price_snapshot' => $line->cost_price_snapshot,
                    'price_status' => $line->price_status,
                    'discount_percent' => $line->discount_percent,
                    'discount_type' => $line->discount_type,
                    'discount_value' => $line->discount_value,
                    'tax_name_snapshot' => $line->tax_name_snapshot,
                    'tax_rate' => $line->tax_rate,
                    'line_subtotal' => $line->line_subtotal,
                    'line_discount' => $line->line_discount,
                    'line_tax' => $line->line_tax,
                    'line_total' => $line->line_total,
                    'affects_inventory' => $line->affects_inventory,
                ]);
            }

            app(FinanceAuditService::class)->record(
                $locked,
                'correction_started',
                $actorId,
                $reason,
                $this->snapshot($locked),
                ['replacement_document_id' => $replacement->id],
            );

            return $replacement->fresh($this->relations());
        }, 3);
    }

    public function void(FinancialDocument $document, string $reason, int $actorId): FinancialDocument
    {
        return DB::transaction(function () use ($document, $reason, $actorId): FinancialDocument {
            $locked = FinancialDocument::query()
                ->with('lines')
                ->lockForUpdate()
                ->findOrFail($document->id);

            if (! in_array($locked->status, ['draft', 'issued', 'partially_paid', 'paid', 'overpaid'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['This document cannot be voided.'],
                ]);
            }

            if ($locked->status !== 'draft') {
                app(AccountingPeriodService::class)->assertOpen($locked->issue_date);
            }

            $before = $this->snapshot($locked);

            /*
             * Payments linked to an invoice entered by mistake are not lost: their allocations are
             * released so the payment remains on the party's account as advance credit.
             */
            $releasedAllocations = CashAllocation::query()
                ->where('financial_document_id', $locked->id)
                ->whereHas('movement', function ($query): void {
                    $query
                        ->where('status', 'draft')
                        ->orWhere(function ($posted): void {
                            $posted
                                ->where('status', 'posted')
                                ->where(function ($effective): void {
                                    $effective
                                        ->where('method', '!=', 'check')
                                        ->orWhereNull('check_status')
                                        ->orWhereNotIn('check_status', ['bounced', 'cancelled']);
                                });
                        });
                })
                ->with('movement:id,number')
                ->get();

            CashAllocation::query()
                ->whereKey($releasedAllocations->modelKeys())
                ->delete();

            app(FinanceInventoryService::class)->applyDocumentDelta(
                $locked,
                null,
                $actorId,
                $locked->id,
            );

            $locked->status = 'voided';
            $locked->paid_total = '0.0000';
            $locked->balance_due = '0.0000';
            $locked->credit_total = '0.0000';
            $locked->updated_by = $actorId;
            $locked->save();

            app(FinanceAuditService::class)->record(
                $locked,
                'voided',
                $actorId,
                $reason,
                $before,
                [
                    ...$this->snapshot($locked),
                    'released_allocations' => $releasedAllocations
                        ->map(fn (CashAllocation $allocation): array => [
                            'cash_movement_id' => $allocation->cash_movement_id,
                            'number' => $allocation->movement?->number,
                            'amount' => $allocation->amount,
                        ])
                        ->values()
                        ->all(),
                ],
            );

            return $locked->fresh($this->relations());
        }, 3);
    }

    /** @return array<int, string> */
    public function relations(): array
    {
        return [
            'party.roles',
            'warehouse',
            'department',
            'lines.product',
            'lines.warehouse',
            'lines.taxRule',
            'allocations.movement',
        ];
    }

    public function snapshot(FinancialDocument $document): array
    {
        $document->loadMissing('lines');

        return [
            'id' => $document->id,
            'number' => $document->number,
            'status' => $document->status,
            'party_id' => $document->party_id,
            'seller_tax_snapshot' => $document->seller_tax_snapshot,
            'buyer_tax_snapshot' => $document->buyer_tax_snapshot,
            'issue_date' => $document->issue_date?->format('Y-m-d'),
            'due_date' => $document->due_date?->format('Y-m-d'),
            'currency' => $document->currency,
            'subtotal' => $document->subtotal,
            'tax_total' => $document->tax_total,
            'total' => $document->total,
            'lines' => $document->lines->map(fn ($line) => [
                'product_id' => $line->product_id,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'discount_type' => $line->discount_type,
                'discount_value' => $line->discount_value,
                'line_discount' => $line->line_discount,
                'line_total' => $line->line_total,
            ])->all(),
        ];
    }

    public function message(string $arabic, string $english): string
    {
        return app()->getLocale() === 'ar' ? $arabic : $english;
    }
}
