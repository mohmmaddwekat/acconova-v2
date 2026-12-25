<?php

namespace App\Actions\Documents;

use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\User;
use App\Queries\Documents\DocumentFulfillmentQuery;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class RecordDocumentFulfillment
{
    /** @var list<string> */
    private const FULFILLABLE_STATUSES = ['issued', 'partially_paid', 'paid', 'overpaid'];

    public function __construct(
        private TenantContext $tenant,
        private DocumentFulfillmentQuery $fulfillments,
    ) {}

    /**
     * Record a delivery (sale) or receipt (purchase) against an inventory line.
     * Operational tracking only: totals, accounting and stock are untouched.
     *
     * @param  array{line_id: int, quantity: numeric-string|int|float, occurred_on: string, note?: ?string}  $data
     */
    public function execute(FinancialDocument $document, User $user, array $data): void
    {
        abort_unless(
            in_array($document->status, self::FULFILLABLE_STATUSES, true),
            422,
            'Fulfillment can only be tracked on issued invoices.',
        );

        $line = $document->lines->firstWhere('id', (int) $data['line_id']);

        abort_unless($line instanceof FinancialDocumentLine, 404);
        abort_unless(
            (bool) $line->affects_inventory,
            422,
            'Only inventory-affecting lines can be delivered or received.',
        );

        $remaining = max((float) $line->quantity - $this->fulfillments->fulfilledQuantity($line->id), 0);

        abort_if(
            (float) $data['quantity'] > $remaining + 0.00005,
            422,
            'Fulfillment quantity exceeds the remaining invoice quantity.',
        );

        DB::table('financial_line_fulfillments')->insert([
            'organization_id' => $this->tenant->id(),
            'financial_document_line_id' => $line->id,
            'quantity' => $data['quantity'],
            'occurred_on' => $data['occurred_on'],
            'note' => isset($data['note']) ? trim((string) $data['note']) ?: null : null,
            'created_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
