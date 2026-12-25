<?php

namespace App\Queries\Inventory;

use App\Enums\StockMovementType;
use App\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Per-product sales, production use and movement dates that feed the inventory intelligence report.
 * Every method returns values keyed by product id.
 */
class InventoryDemandQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Quantity sold on issued sale invoices in the last N days.
     *
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, mixed>
     */
    public function soldQuantity(Collection $productIds, int $days): Collection
    {
        return DB::table('financial_document_lines as l')
            ->join('financial_documents as d', 'd.id', '=', 'l.financial_document_id')
            ->where('l.organization_id', $this->tenant->id())
            ->where('d.organization_id', $this->tenant->id())
            ->where('d.kind', 'sale_invoice')
            ->whereIn('d.status', ['issued', 'partially_paid', 'paid', 'overpaid'])
            ->whereDate('d.issue_date', '>=', now()->subDays($days)->toDateString())
            ->whereIn('l.product_id', $productIds)
            ->groupBy('l.product_id')
            ->selectRaw('l.product_id, COALESCE(SUM(l.quantity), 0) as qty')
            ->pluck('qty', 'product_id');
    }

    /**
     * Quantity used up by production in the last N days.
     *
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, mixed>
     */
    public function productionConsumption(Collection $productIds, int $days): Collection
    {
        return $this->movements($productIds)
            ->where('type', StockMovementType::ProductionOut->value)
            ->where('created_at', '>=', now()->subDays($days))
            ->selectRaw('product_id, COALESCE(SUM(ABS(quantity)), 0) as qty')
            ->groupBy('product_id')
            ->pluck('qty', 'product_id');
    }

    /**
     * When stock last left, by sale, production or supplier return.
     *
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, mixed>
     */
    public function lastOutbound(Collection $productIds): Collection
    {
        return $this->movements($productIds)
            ->whereIn('type', [StockMovementType::Sale->value, StockMovementType::ProductionOut->value, StockMovementType::SupplierReturn->value])
            ->selectRaw('product_id, MAX(created_at) as last_outbound_at')
            ->groupBy('product_id')
            ->pluck('last_outbound_at', 'product_id');
    }

    /**
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, mixed>
     */
    public function lastMovement(Collection $productIds): Collection
    {
        return $this->movements($productIds)
            ->selectRaw('product_id, MAX(created_at) as last_movement_at')
            ->groupBy('product_id')
            ->pluck('last_movement_at', 'product_id');
    }

    /**
     * When stock first came in: opening, purchase, transfer in, production or customer return.
     *
     * @param  Collection<int, int>  $productIds
     * @return Collection<int, mixed>
     */
    public function firstInbound(Collection $productIds): Collection
    {
        return $this->movements($productIds)
            ->whereIn('type', [
                StockMovementType::Opening->value, StockMovementType::Purchase->value, StockMovementType::TransferIn->value,
                StockMovementType::ProductionIn->value, StockMovementType::CustomerReturn->value,
            ])
            ->selectRaw('product_id, MIN(created_at) as first_inbound_at')
            ->groupBy('product_id')
            ->pluck('first_inbound_at', 'product_id');
    }

    /**
     * @param  Collection<int, int>  $productIds
     */
    private function movements(Collection $productIds): Builder
    {
        return DB::table('stock_movements')
            ->where('organization_id', $this->tenant->id())
            ->whereIn('product_id', $productIds);
    }
}
