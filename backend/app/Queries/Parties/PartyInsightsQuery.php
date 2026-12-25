<?php

namespace App\Queries\Parties;

use App\Enums\StockMovementType;
use App\Models\CashMovement;
use App\Models\FinancialDocument;
use App\Models\FinancialDocumentLine;
use App\Models\Party;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The 360-degree commercial view of one party: sales, purchases, cash, top products and supplier performance.
 */
class PartyInsightsQuery
{
    private const OPERATIONAL = ['issued', 'partially_paid', 'paid', 'overpaid'];

    /**
     * @return array<string, mixed>
     */
    public function build(Party $party): array
    {
        $sales = $this->documents($party, 'sale_invoice');
        $purchases = $this->documents($party, 'purchase_invoice');
        $cash = $this->effectiveCash($party);
        $receipts = (clone $cash)->where('direction', 'incoming');
        $payments = (clone $cash)->where('direction', 'outgoing');

        return [
            'customer' => [
                'invoice_count' => (clone $sales)->count(),
                'sales_total' => $this->money((clone $sales)->sum('total')),
                'outstanding' => $this->money((clone $sales)->sum('balance_due')),
                'receipts_total' => $this->money((clone $receipts)->sum('amount')),
                'profitability' => $this->customerProfitability($party),
            ],
            'supplier' => [
                'invoice_count' => (clone $purchases)->count(),
                'purchase_total' => $this->money((clone $purchases)->sum('total')),
                'outstanding' => $this->money((clone $purchases)->sum('balance_due')),
                'payments_total' => $this->money((clone $payments)->sum('amount')),
                'performance' => $this->supplierPerformance($party, (clone $purchases)->count()),
            ],
            'top_products' => $this->topProducts($party),
            'recent_documents' => $this->recentDocuments($party),
            'recent_cash' => $this->recentCash($party),
            'last_activity_at' => collect([
                (clone $sales)->max('updated_at'),
                (clone $purchases)->max('updated_at'),
                (clone $cash)->max('updated_at'),
                $party->updated_at,
            ])->filter()->max(),
        ];
    }

    /**
     * @return Builder<FinancialDocument>
     */
    private function documents(Party $party, string $kind): Builder
    {
        return FinancialDocument::query()->where('party_id', $party->id)->where('kind', $kind)->whereIn('status', self::OPERATIONAL);
    }

    /**
     * Posted cash movements that still count: not reversed, and not a bounced or cancelled cheque.
     *
     * @return Builder<CashMovement>
     */
    private function effectiveCash(Party $party): Builder
    {
        return CashMovement::query()
            ->where('party_id', $party->id)->where('status', 'posted')->whereNull('reversal_of_id')
            ->where(function ($query): void {
                $query->where('method', '!=', 'check')->orWhereNull('check_status')->orWhereNotIn('check_status', ['bounced', 'cancelled']);
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function topProducts(Party $party): Collection
    {
        return FinancialDocumentLine::query()
            ->join('financial_documents', 'financial_documents.id', '=', 'financial_document_lines.financial_document_id')
            ->leftJoin('products', 'products.id', '=', 'financial_document_lines.product_id')
            ->where('financial_documents.party_id', $party->id)
            ->whereIn('financial_documents.status', self::OPERATIONAL)
            ->selectRaw('financial_document_lines.product_id,
                 COALESCE(products.name, financial_document_lines.description) as label,
                 financial_documents.kind,
                 SUM(financial_document_lines.quantity) as quantity,
                 SUM(financial_document_lines.line_total) as total')
            ->groupBy('financial_document_lines.product_id', 'products.name', 'financial_document_lines.description', 'financial_documents.kind')
            ->orderByDesc('total')->limit(8)->get()
            ->map(fn ($row) => [
                'product_id' => $row->product_id,
                'label' => $row->label,
                'kind' => $row->kind,
                'quantity' => (string) $row->quantity,
                'total' => (string) $row->total,
            ])->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function recentDocuments(Party $party): Collection
    {
        return FinancialDocument::query()->where('party_id', $party->id)->with('party:id,name,company_name')
            ->latest('issue_date')->latest('id')->limit(8)->get()
            ->map(fn (FinancialDocument $document) => [
                'id' => $document->id,
                'kind' => $document->kind,
                'number' => $document->number,
                'status' => $document->status,
                'date' => $document->issue_date?->format('Y-m-d'),
                'total' => $document->total,
                'balance_due' => $document->balance_due,
                'currency' => $document->currency,
            ])->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function recentCash(Party $party): Collection
    {
        return CashMovement::query()->where('party_id', $party->id)->latest('movement_date')->latest('id')->limit(8)->get()
            ->map(fn (CashMovement $movement) => [
                'id' => $movement->id,
                'direction' => $movement->direction,
                'number' => $movement->number,
                'status' => $movement->status,
                'date' => $movement->movement_date?->format('Y-m-d'),
                'amount' => $movement->amount,
                'currency' => $movement->currency,
                'method' => $movement->method,
            ])->values();
    }

    /**
     * An estimate: invoice lines may not snapshot their historical cost, so the current catalog cost is the fallback.
     *
     * @return array<string, string>
     */
    private function customerProfitability(Party $party): array
    {
        $row = FinancialDocumentLine::query()
            ->join('financial_documents as profit_documents', 'profit_documents.id', '=', 'financial_document_lines.financial_document_id')
            ->leftJoin('products as profit_products', 'profit_products.id', '=', 'financial_document_lines.product_id')
            ->where('profit_documents.party_id', $party->id)
            ->where('profit_documents.kind', 'sale_invoice')
            ->whereIn('profit_documents.status', self::OPERATIONAL)
            ->selectRaw('COALESCE(SUM(financial_document_lines.line_total - financial_document_lines.line_tax), 0) as revenue,
                 COALESCE(SUM(financial_document_lines.quantity * COALESCE(financial_document_lines.cost_price_snapshot, profit_products.cost_price, 0)), 0) as estimated_cost')
            ->first();

        $revenue = (float) ($row?->revenue ?? 0);
        $cost = (float) ($row?->estimated_cost ?? 0);
        $profit = $revenue - $cost;

        return [
            'revenue' => $this->money($revenue),
            'estimated_cost' => $this->money($cost),
            'gross_profit_estimate' => $this->money($profit),
            'margin_estimate_percent' => number_format($revenue > 0 ? $profit / $revenue * 100 : 0, 2, '.', ''),
            'basis' => 'issue_cost_snapshot_with_current_cost_fallback',
        ];
    }

    /**
     * Operational supplier score: 30% price stability, 30% receipt speed, 20% open-line completion, 20% linked return rate.
     *
     * @return array<string, mixed>
     */
    private function supplierPerformance(Party $party, int $invoiceCount): array
    {
        $priceRows = $this->purchasePriceRows($party);
        $averagePriceChange = $this->averagePriceChange($priceRows);
        $averageReceiptDays = $this->averageReceiptDays($party);
        $delayedOpenLines = $this->delayedOpenLines($party);

        $purchasedQuantity = (float) $priceRows->sum(fn ($row): float => (float) $row->quantity);
        $returned = $this->supplierReturnQuantity($party);
        $returnRate = $purchasedQuantity > 0 ? $returned / $purchasedQuantity * 100 : 0;

        $priceStability = max(0, 100 - min(100, $averagePriceChange * 2));
        $receiptSpeed = $averageReceiptDays === null ? 70 : match (true) {
            $averageReceiptDays <= 7 => 100,
            $averageReceiptDays <= 14 => 90,
            $averageReceiptDays <= 30 => 75,
            default => 50,
        };
        $completion = max(50, 100 - min(50, $delayedOpenLines * 10));
        $returns = max(0, 100 - min(100, $returnRate * 5));
        $score = $priceStability * 0.30 + $receiptSpeed * 0.30 + $completion * 0.20 + $returns * 0.20;

        return [
            'score' => $invoiceCount > 0 ? round($score, 1) : null,
            'sample_invoice_count' => $invoiceCount,
            'data_quality' => $invoiceCount > 0 ? 'measured' : 'insufficient',
            'price_stability_score' => round($priceStability, 1),
            'receipt_speed_score' => round($receiptSpeed, 1),
            'completion_score' => round($completion, 1),
            'returns_score' => round($returns, 1),
            'average_price_change_percent' => round($averagePriceChange, 2),
            'average_receipt_days' => $averageReceiptDays === null ? null : round($averageReceiptDays, 1),
            'delayed_open_lines' => $delayedOpenLines,
            'supplier_return_rate_percent' => round($returnRate, 2),
            'methodology' => 'Operational score: 30% price stability, 30% receipt speed, 20% open-line completion, 20% linked supplier-return rate.',
        ];
    }

    /**
     * @return Collection<int, object>
     */
    private function purchasePriceRows(Party $party): Collection
    {
        return FinancialDocumentLine::query()
            ->join('financial_documents as score_documents', 'score_documents.id', '=', 'financial_document_lines.financial_document_id')
            ->where('score_documents.party_id', $party->id)
            ->where('score_documents.kind', 'purchase_invoice')
            ->whereIn('score_documents.status', self::OPERATIONAL)
            ->whereNotNull('financial_document_lines.product_id')
            ->orderBy('financial_document_lines.product_id')->orderBy('score_documents.issue_date')->orderBy('financial_document_lines.id')
            ->get(['financial_document_lines.product_id', 'financial_document_lines.unit_price', 'financial_document_lines.quantity', 'score_documents.issue_date', 'score_documents.id as document_id']);
    }

    /**
     * Mean absolute percentage change between consecutive purchase prices of the same product.
     *
     * @param  Collection<int, object>  $rows
     */
    private function averagePriceChange(Collection $rows): float
    {
        $changes = [];

        foreach ($rows->groupBy('product_id') as $productRows) {
            $previous = null;

            foreach ($productRows as $row) {
                $current = (float) $row->unit_price;

                if ($previous !== null && $previous > 0) {
                    $changes[] = abs(($current - $previous) / $previous * 100);
                }

                $previous = $current;
            }
        }

        return $changes === [] ? 0 : array_sum($changes) / count($changes);
    }

    private function averageReceiptDays(Party $party): ?float
    {
        $days = DB::table('financial_line_fulfillments as fulfillments')
            ->join('financial_document_lines as receipt_lines', 'receipt_lines.id', '=', 'fulfillments.financial_document_line_id')
            ->join('financial_documents as receipt_documents', 'receipt_documents.id', '=', 'receipt_lines.financial_document_id')
            ->where('receipt_documents.party_id', $party->id)
            ->where('receipt_documents.kind', 'purchase_invoice')
            ->get(['fulfillments.occurred_on', 'receipt_documents.issue_date'])
            ->map(fn ($row): float => max(0, (float) Carbon::parse($row->issue_date)->diffInDays(Carbon::parse($row->occurred_on))));

        return $days->isEmpty() ? null : (float) $days->avg();
    }

    /**
     * Purchase lines older than 30 days that are not fully received.
     */
    private function delayedOpenLines(Party $party): int
    {
        return DB::table('financial_document_lines as delayed_lines')
            ->join('financial_documents as delayed_documents', 'delayed_documents.id', '=', 'delayed_lines.financial_document_id')
            ->leftJoinSub(
                DB::table('financial_line_fulfillments')->selectRaw('financial_document_line_id, SUM(quantity) as fulfilled_quantity')->groupBy('financial_document_line_id'),
                'fulfilled', 'fulfilled.financial_document_line_id', '=', 'delayed_lines.id',
            )
            ->where('delayed_documents.party_id', $party->id)
            ->where('delayed_documents.kind', 'purchase_invoice')
            ->whereIn('delayed_documents.status', self::OPERATIONAL)
            ->whereDate('delayed_documents.issue_date', '<=', now()->subDays(30)->toDateString())
            ->whereRaw('COALESCE(fulfilled.fulfilled_quantity, 0) < delayed_lines.quantity')
            ->count();
    }

    private function supplierReturnQuantity(Party $party): float
    {
        $ids = $this->documents($party, 'purchase_invoice')->pluck('id');

        return (float) DB::table('stock_movements')
            ->where('type', StockMovementType::SupplierReturn->value)
            ->where('reference_type', 'financial_document')
            ->whereIn('reference_id', $ids)
            ->sum(DB::raw('ABS(quantity)'));
    }

    private function money(mixed $value): string
    {
        return number_format((float) $value, 4, '.', '');
    }
}
