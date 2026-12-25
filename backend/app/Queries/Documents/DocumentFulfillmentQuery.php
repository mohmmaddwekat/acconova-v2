<?php

namespace App\Queries\Documents;

use App\Models\FinancialDocument;
use App\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads delivery / receipt events recorded against invoice lines.
 */
class DocumentFulfillmentQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The invoice's fulfillment events, newest first, grouped by line id.
     *
     * @return Collection<int|string, Collection<int, object>>
     */
    public function eventsByLine(FinancialDocument $document): Collection
    {
        return DB::table('financial_line_fulfillments')
            ->where('organization_id', $this->tenant->id())
            ->whereIn('financial_document_line_id', $document->lines->pluck('id'))
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->get()
            ->groupBy('financial_document_line_id');
    }

    public function fulfilledQuantity(int $lineId): float
    {
        return (float) DB::table('financial_line_fulfillments')
            ->where('organization_id', $this->tenant->id())
            ->where('financial_document_line_id', $lineId)
            ->sum('quantity');
    }

    /**
     * The id of an event that belongs to one of the invoice's lines.
     */
    public function eventId(FinancialDocument $document, int $fulfillmentId): ?int
    {
        $id = DB::table('financial_line_fulfillments as f')
            ->join('financial_document_lines as l', 'l.id', '=', 'f.financial_document_line_id')
            ->where('f.organization_id', $this->tenant->id())
            ->where('l.financial_document_id', $document->id)
            ->where('f.id', $fulfillmentId)
            ->value('f.id');

        return $id !== null ? (int) $id : null;
    }
}
