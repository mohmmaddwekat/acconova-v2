<?php

namespace App\Http\Resources;

use App\Models\TaxInvoicePrint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TaxInvoicePrint
 */
class TaxInvoicePrintResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'financial_document_id' => $this->financial_document_id,
            'customer_name' => $this->customer_name,
            'owner_name' => $this->owner_name,
            'operator_number' => $this->operator_number,
            'issued_on' => $this->issued_on->toDateString(),
            'lines' => $this->lines,
            'total' => (string) $this->total,
            'notes' => $this->notes,
        ];
    }
}
