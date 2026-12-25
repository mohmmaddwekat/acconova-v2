<?php

namespace App\Http\Resources;

use App\Models\FinancialDocument;
use App\Models\SupplierPaymentPlan;
use App\Services\Finance\SupplierPaymentPlanService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stored supplier payment plan with what each payment looks like against the books today.
 *
 * @mixin SupplierPaymentPlan
 */
class SupplierPaymentPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing('items');
        $balances = FinancialDocument::query()->whereIn('id', $this->items->pluck('financial_document_id')->filter())->pluck('balance_due', 'id');

        return [
            'id' => $this->id,
            'status' => $this->status,
            'as_of' => $this->as_of->toDateString(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approved_by' => $this->approved_by,
            'previous_plan_id' => $this->previous_plan_id,
            'plan' => $this->payload,
            'items' => $this->items->map(fn ($item): array => [
                'id' => $item->id,
                'key' => $item->item_key,
                'party_id' => $item->party_id,
                'amount' => $item->amount,
                'pay_on' => $item->pay_on->toDateString(),
                'kind' => $item->kind,
                'depends_on_expected' => $item->depends_on_expected,
                'invoice_balance_now' => $item->financial_document_id ? (string) ($balances[$item->financial_document_id] ?? '0') : null,
                'settled_since' => $item->financial_document_id !== null && (float) ($balances[$item->financial_document_id] ?? 0) <= 0.004,
            ])->values(),
            'notice' => SupplierPaymentPlanService::DISCLAIMER,
        ];
    }
}
