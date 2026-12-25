<?php

namespace App\Queries\Inventory;

use App\Models\Product;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Warehouse transfer requests. They have no model, so they are read as plain rows.
 */
class InventoryTransferQuery
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * The 250 newest requests with product, warehouse and people names.
     *
     * @return Collection<int, object>
     */
    public function list(string $status): Collection
    {
        $query = DB::table('inventory_transfer_requests as transfers')
            ->join('products as products', 'products.id', '=', 'transfers.product_id')
            ->join('warehouses as source', 'source.id', '=', 'transfers.source_warehouse_id')
            ->join('warehouses as destination', 'destination.id', '=', 'transfers.destination_warehouse_id')
            ->leftJoin('users as requester', 'requester.id', '=', 'transfers.requested_by')
            ->leftJoin('users as approver', 'approver.id', '=', 'transfers.approved_by')
            ->where('transfers.organization_id', $this->tenant->id());

        if ($status !== 'all') {
            $query->where('transfers.status', $status);
        }

        return $query->latest('transfers.id')->limit(250)->get([
            'transfers.id', 'transfers.product_id', 'products.name as product_name', 'products.sku',
            'transfers.source_warehouse_id', 'source.name as source_warehouse_name',
            'transfers.destination_warehouse_id', 'destination.name as destination_warehouse_name',
            'transfers.quantity', 'transfers.status', 'transfers.note',
            'transfers.requested_by', 'requester.name as requested_by_name',
            'transfers.approved_by', 'approver.name as approved_by_name',
            'transfers.approved_at', 'transfers.shipped_at', 'transfers.received_at', 'transfers.created_at',
        ]);
    }

    /**
     * Products that hold stock and warehouses to choose from when asking for a transfer.
     *
     * @return array{products: EloquentCollection<int, Product>, warehouses: EloquentCollection<int, Warehouse>}
     */
    public function options(): array
    {
        return [
            'products' => Product::query()->usableForNewBusiness()->where('track_inventory', true)
                ->orderBy('name')->limit(1000)->get(['id', 'name', 'sku', 'unit']),
            'warehouses' => Warehouse::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'code']),
        ];
    }

    /**
     * Lock and return one request of this workspace, or a 404.
     */
    public function lockOwned(int $id): object
    {
        $row = DB::table('inventory_transfer_requests')
            ->where('organization_id', $this->tenant->id())
            ->where('id', $id)
            ->lockForUpdate()
            ->first();
        abort_unless($row, 404);

        return $row;
    }
}
