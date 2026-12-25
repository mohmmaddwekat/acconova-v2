<?php

namespace App\Actions\Documents;

use App\Models\FinancialDocument;
use App\Queries\Documents\DocumentFulfillmentQuery;
use Illuminate\Support\Facades\DB;

class DeleteDocumentFulfillment
{
    public function __construct(private DocumentFulfillmentQuery $fulfillments) {}

    /**
     * Remove a fulfillment event; 404 when it is not on the invoice.
     */
    public function execute(FinancialDocument $document, int $fulfillmentId): void
    {
        $id = $this->fulfillments->eventId($document, $fulfillmentId);

        abort_unless($id !== null, 404);

        DB::table('financial_line_fulfillments')->where('id', $id)->delete();
    }
}
