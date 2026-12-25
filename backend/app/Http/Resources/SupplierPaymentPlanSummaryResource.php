<?php

namespace App\Http\Resources;

use App\Models\SupplierPaymentPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stored supplier payment plan as listed.
 *
 * @mixin SupplierPaymentPlan
 */
class SupplierPaymentPlanSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'as_of' => $this->as_of->toDateString(),
            'scenario' => $this->scenario,
            'planned_total' => $this->planned_total,
            'unfunded_total' => $this->unfunded_total,
            'approved_at' => $this->approved_at?->toIso8601String(),
        ];
    }
}
