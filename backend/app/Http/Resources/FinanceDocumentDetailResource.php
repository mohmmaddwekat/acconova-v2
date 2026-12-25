<?php

namespace App\Http\Resources;

use App\Models\FinancialDocument;
use App\Services\Finance\FinanceDocumentService;
use Illuminate\Http\Request;

/**
 * An invoice with its lines, allocations, party and warnings.
 *
 * @mixin FinancialDocument
 */
class FinanceDocumentDetailResource extends FinanceDocumentRowResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'root_document_id' => $this->root_document_id,
            'corrected_from_id' => $this->corrected_from_id,
            'warehouse_id' => $this->warehouse_id,
            'department_id' => $this->department_id,
            'branch_label' => $this->branch_label,
            'exchange_rate' => $this->exchange_rate,
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'document_discount_type' => $this->document_discount_type,
            'document_discount_value' => $this->document_discount_value,
            'tax_total' => $this->tax_total,
            'shipping_total' => $this->shipping_total,
            'seller_tax_snapshot' => $this->seller_tax_snapshot,
            'buyer_tax_snapshot' => $this->buyer_tax_snapshot,
            'payment_terms' => $this->payment_terms,
            'notes' => $this->notes,
            'internal_notes' => $this->internal_notes,
            'correction_reason' => $this->correction_reason,
            'issued_at' => $this->issued_at?->toIso8601String(),
            'warnings' => app(FinanceDocumentService::class)->warnings($this->resource),
            'party_detail' => $this->party ? [
                'id' => $this->party->id,
                'name' => $this->party->company_name ?: $this->party->name,
                'email' => $this->party->email,
                'phone' => $this->party->phone,
                'tax_number' => $this->party->tax_number,
                'address_line_1' => $this->party->address_line_1,
                'address_line_2' => $this->party->address_line_2,
                'city' => $this->party->city,
                'postal_code' => $this->party->postal_code,
                'country_code' => $this->party->country_code,
                'region_code' => $this->party->state,
            ] : null,
            'lines' => $this->lines->map(fn ($line) => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'warehouse_id' => $line->warehouse_id,
                'tax_rule_id' => $line->tax_rule_id,
                'description' => $line->description,
                'sku' => $line->sku_snapshot,
                'unit' => $line->unit_snapshot,
                'quantity' => $line->quantity,
                'unit_price' => $line->unit_price,
                'price_status' => $line->price_status,
                'discount_percent' => $line->discount_percent,
                'discount_type' => $line->discount_type,
                'discount_value' => $line->discount_value,
                'tax_name' => $line->tax_name_snapshot,
                'tax_rate' => $line->tax_rate,
                'line_subtotal' => $line->line_subtotal,
                'line_discount' => $line->line_discount,
                'line_tax' => $line->line_tax,
                'line_total' => $line->line_total,
                'affects_inventory' => (bool) $line->affects_inventory,
            ])->values(),
            'allocations' => $this->allocations->map(fn ($allocation) => [
                'id' => $allocation->id,
                'cash_movement_id' => $allocation->cash_movement_id,
                'cash_number' => $allocation->movement?->number,
                'amount' => $allocation->amount,
                'movement_date' => $allocation->movement?->movement_date?->format('Y-m-d'),
                'method' => $allocation->movement?->method,
                'status' => $allocation->movement?->status,
                'check_number' => $allocation->movement?->check_number,
                'check_due_date' => $allocation->movement?->check_due_date?->format('Y-m-d'),
                'check_status' => $allocation->movement?->check_status,
            ])->values(),
        ];
    }
}
