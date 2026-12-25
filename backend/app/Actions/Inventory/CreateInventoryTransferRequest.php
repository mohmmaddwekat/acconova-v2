<?php

namespace App\Actions\Inventory;

use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class CreateInventoryTransferRequest
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Ask to move stock between two warehouses. Nothing moves until the request is approved, shipped and received.
     *
     * @param  array<string, mixed>  $data  validated transfer input
     * @return int the request id
     */
    public function execute(User $user, array $data): int
    {
        $product = Product::query()->usableForNewBusiness()->findOrFail((int) $data['product_id']);
        abort_unless($product->tracksInventory(), 422);

        Warehouse::query()->findOrFail((int) $data['source_warehouse_id']);
        Warehouse::query()->findOrFail((int) $data['destination_warehouse_id']);

        return DB::table('inventory_transfer_requests')->insertGetId([
            'organization_id' => $this->tenant->id(),
            'product_id' => $product->id,
            'source_warehouse_id' => (int) $data['source_warehouse_id'],
            'destination_warehouse_id' => (int) $data['destination_warehouse_id'],
            'quantity' => $data['quantity'],
            'status' => 'requested',
            'note' => isset($data['note']) ? trim((string) $data['note']) ?: null : null,
            'requested_by' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
