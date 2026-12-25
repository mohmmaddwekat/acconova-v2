<?php

namespace App\Services\Billing;

use App\Models\BillingInvoice;
use App\Models\Organization;

class InvoicePageData
{
    /**
     * Display values for the printable invoice page (escaped by the view).
     *
     * @return array<string, string>
     */
    public function for(BillingInvoice $invoice, Organization $organization): array
    {
        return [
            'number' => (string) ($invoice->number ?: '#'.$invoice->id),
            'status' => (string) ($invoice->status ?: '—'),
            'currency' => strtoupper((string) ($invoice->currency ?: 'USD')),
            'issued' => (string) ($invoice->issued_at?->format('Y-m-d') ?: '—'),
            'due' => (string) ($invoice->due_at?->format('Y-m-d') ?: '—'),
            'amount' => number_format(((int) $invoice->amount_due_minor) / 100, 2),
            'paid' => number_format(((int) $invoice->amount_paid_minor) / 100, 2),
            'workspace' => (string) ($organization->name ?? 'Workspace'),
        ];
    }
}
