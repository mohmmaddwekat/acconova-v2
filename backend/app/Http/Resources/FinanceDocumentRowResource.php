<?php

namespace App\Http\Resources;

use App\Models\FinancialDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An invoice as shown in lists.
 *
 * @mixin FinancialDocument
 */
class FinanceDocumentRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'external_number' => $this->external_number,
            'kind' => $this->kind,
            'status' => $this->status,
            'revision' => $this->revision,
            'party' => $this->party ? [
                'id' => $this->party->id,
                'name' => $this->party->company_name ?: $this->party->name,
            ] : null,
            'issue_date' => $this->issue_date->format('Y-m-d'),
            'due_date' => $this->due_date?->format('Y-m-d'),
            'activity_type' => $this->activity_type,
            'market_type' => $this->market_type,
            'currency' => $this->currency,
            'total' => $this->total,
            'paid_total' => $this->paid_total,
            'balance_due' => $this->balance_due,
            'credit_total' => $this->credit_total,
        ];
    }
}
