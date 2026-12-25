<?php

namespace App\Queries\Governance;

use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Collection;

/**
 * Deleted parties, products and warehouses a user is allowed to restore.
 */
class DeletedRecordQuery
{
    /**
     * Up to 250 of each kind, newest deletion first overall.
     *
     * @return list<array<string, mixed>>
     */
    public function restorableBy(User $user): array
    {
        $items = collect()
            ->merge($this->parties($user))
            ->merge($this->products($user))
            ->merge($this->warehouses($user));

        return $items->sortByDesc('deleted_at')->values()->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function parties(User $user): Collection
    {
        return Party::onlyTrashed()->latest('deleted_at')->limit(250)
            ->get(['id', 'organization_id', 'name', 'company_name', 'deleted_at'])
            ->filter(fn (Party $party): bool => $user->can('restore', $party))
            ->map(fn (Party $party): array => [
                'type' => 'party',
                'id' => $party->id,
                'name' => $party->company_name ?: $party->name ?: '#'.$party->id,
                'deleted_at' => $party->deleted_at?->toIso8601String(),
                'source_url' => '/app/parties',
            ])->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function products(User $user): Collection
    {
        return Product::onlyTrashed()->latest('deleted_at')->limit(250)
            ->get(['id', 'organization_id', 'name', 'sku', 'deleted_at'])
            ->filter(fn (Product $product): bool => $user->can('restore', $product))
            ->map(fn (Product $product): array => [
                'type' => 'product',
                'id' => $product->id,
                'name' => $product->name,
                'detail' => $product->sku,
                'deleted_at' => $product->deleted_at?->toIso8601String(),
                'source_url' => '/app/products',
            ])->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function warehouses(User $user): Collection
    {
        return Warehouse::onlyTrashed()->latest('deleted_at')->limit(250)
            ->get(['id', 'organization_id', 'name', 'code', 'deleted_at'])
            ->filter(fn (Warehouse $warehouse): bool => $user->can('restore', $warehouse))
            ->map(fn (Warehouse $warehouse): array => [
                'type' => 'warehouse',
                'id' => $warehouse->id,
                'name' => $warehouse->name,
                'detail' => $warehouse->code,
                'deleted_at' => $warehouse->deleted_at?->toIso8601String(),
                'source_url' => '/app/inventory',
            ])->values();
    }
}
