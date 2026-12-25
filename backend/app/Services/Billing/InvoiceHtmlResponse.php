<?php

namespace App\Services\Billing;

use App\Models\BillingInvoice;
use App\Models\Organization;
use Illuminate\Http\Response;

/**
 * The printable invoice page, locked down with a nonce-only content security policy.
 */
class InvoiceHtmlResponse
{
    public function __construct(private InvoicePageData $page) {}

    public function make(BillingInvoice $invoice, Organization $organization): Response
    {
        abort_unless((int) $invoice->organization_id === (int) $organization->id, 404);

        $nonce = base64_encode(random_bytes(16));

        return response(view('billing.invoice', [...$this->page->for($invoice, $organization), 'nonce' => $nonce])->render())
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; script-src 'nonce-{$nonce}'; base-uri 'none'; frame-ancestors 'self'");
    }
}
