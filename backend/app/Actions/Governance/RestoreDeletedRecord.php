<?php

namespace App\Actions\Governance;

use App\Actions\Parties\RestoreParty;
use App\Actions\Products\RestoreProduct;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\WarehouseService;

class RestoreDeletedRecord
{
    public function __construct(
        private RestoreParty $parties,
        private RestoreProduct $products,
        private WarehouseService $warehouses,
    ) {}

    /**
     * Bring a deleted party, product or warehouse back. The user must be allowed to restore that record.
     *
     * @return array<string, mixed> what was restored and where to find it
     */
    public function execute(User $user, string $type, int $id): array
    {
        return match ($type) {
            'party' => $this->party($user, $id),
            'product' => $this->product($user, $id),
            'warehouse' => $this->warehouse($user, $id),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function party(User $user, int $id): array
    {
        $party = Party::onlyTrashed()->findOrFail($id);
        abort_unless($user->can('restore', $party), 403);
        $party = $this->parties->execute($party);

        return ['type' => 'party', 'id' => $party->id, 'name' => $party->company_name ?: $party->name, 'url' => '/app/parties?focus='.$party->id];
    }

    /**
     * @return array<string, mixed>
     */
    private function product(User $user, int $id): array
    {
        $product = Product::onlyTrashed()->findOrFail($id);
        abort_unless($user->can('restore', $product), 403);
        $product = $this->products->execute($product);

        return ['type' => 'product', 'id' => $product->id, 'name' => $product->name, 'url' => '/app/products?focus='.$product->id];
    }

    /**
     * @return array<string, mixed>
     */
    private function warehouse(User $user, int $id): array
    {
        $warehouse = Warehouse::onlyTrashed()->findOrFail($id);
        abort_unless($user->can('restore', $warehouse), 403);
        $warehouse = $this->warehouses->restore($warehouse);

        return ['type' => 'warehouse', 'id' => $warehouse->id, 'name' => $warehouse->name, 'url' => '/app/inventory'];
    }
}
