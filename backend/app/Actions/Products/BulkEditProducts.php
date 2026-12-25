<?php

namespace App\Actions\Products;

use App\Models\Product;
use App\Models\User;
use App\Services\Governance\BulkActionLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class BulkEditProducts
{
    public function __construct(private UpdateProduct $updateProduct, private BulkActionLog $log) {}

    /**
     * Apply unit, price and tax changes to up to 100 products atomically and log it. Every product must
     * exist and be updatable by the user before any is changed.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $changes
     * @return int how many products were changed
     */
    public function execute(User $user, array $ids, array $changes): int
    {
        $ids = collect($ids)->map(fn ($id): int => (int) $id)->values();
        $products = Product::query()->whereKey($ids->all())->get()->keyBy('id');

        abort_if($products->count() !== $ids->count(), 404);

        $ordered = $ids->map(fn (int $id): Product => $products->get($id));
        $ordered->each(fn (Product $product) => Gate::authorize('update', $product));

        DB::transaction(function () use ($ordered, $changes, $user): void {
            foreach ($ordered as $product) {
                $this->updateProduct->execute($product, [
                    'type' => $product->type->value,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'description' => $product->description,
                    'unit' => $changes['unit'] ?? $product->unit,
                    'unit_price' => $changes['unit_price'] ?? $product->unit_price,
                    'cost_price' => $product->cost_price,
                    'tax_rate' => $changes['tax_rate'] ?? $product->tax_rate,
                ], $user->id);
            }

            $this->log->record($user, 'product', 'bulk_edit', $ordered->count(), $ordered->pluck('id'), $changes);
        }, 3);

        return $ordered->count();
    }
}
