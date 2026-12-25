<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use App\Models\Product;
use App\Support\InventoryQuantity;
use Illuminate\Validation\ValidationException;

/**
 * The stock held back while a transfer is in transit: still on hand in the
 * source warehouse, but no longer available to sell or move elsewhere.
 * Call inside a transaction.
 */
class TransferShipmentReservation
{
    /**
     * @throws ValidationException when the source warehouse cannot cover the quantity
     */
    public function reserve(int $productId, int $warehouseId, string $quantity): void
    {
        Product::query()->lockForUpdate()->findOrFail($productId);

        $balance = InventoryBalance::query()
            ->where('product_id', $productId)->where('warehouse_id', $warehouseId)
            ->lockForUpdate()->first();

        if (! $balance) {
            throw ValidationException::withMessages(['quantity' => ['The source warehouse has no available stock for this transfer.']]);
        }

        $units = InventoryQuantity::toUnits($quantity);
        $reserved = InventoryQuantity::toUnits($balance->reserved);
        $available = InventoryQuantity::toUnits($balance->on_hand) - $reserved;

        if ($units <= 0 || $available < $units) {
            throw ValidationException::withMessages(['quantity' => ['The source warehouse no longer has enough available stock to ship this transfer.']]);
        }

        $balance->reserved = InventoryQuantity::fromUnits($reserved + $units);
        $balance->save();
    }

    /**
     * Give the held units back to available stock.
     *
     * @throws ValidationException when the reservation is smaller than the transfer
     */
    public function release(int $productId, int $warehouseId, string $quantity): void
    {
        $balance = InventoryBalance::query()
            ->where('product_id', $productId)->where('warehouse_id', $warehouseId)
            ->lockForUpdate()->first();

        abort_unless($balance, 422);

        $units = InventoryQuantity::toUnits($quantity);
        $reserved = InventoryQuantity::toUnits($balance->reserved);

        if ($units <= 0 || $reserved < $units) {
            throw ValidationException::withMessages(['quantity' => ['The in-transit stock reservation is inconsistent. Review this transfer before receiving it.']]);
        }

        $balance->reserved = InventoryQuantity::fromUnits($reserved - $units);
        $balance->save();
    }
}
