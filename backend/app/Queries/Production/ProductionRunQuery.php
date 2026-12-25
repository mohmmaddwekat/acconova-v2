<?php

namespace App\Queries\Production;

use App\Models\ProductionRun;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ProductionRunQuery
{
    /**
     * Relations required by the Production Run APIs.
     *
     * @return list<string>
     */
    public function relations(): array
    {
        return [
            'createdBy:id,name', 'postedBy:id,name', 'reversedBy:id,name', 'outputs.product', 'outputs.warehouse',
            'outputs.recipe', 'outputs.postedMovement', 'outputs.reversedBy:id,name', 'outputs.materials.rawMaterial', 'outputs.materials.warehouse',
        ];
    }

    public function find(string $run): ProductionRun
    {
        return ProductionRun::query()->with($this->relations())->findOrFail($run);
    }

    /**
     * Searchable, sortable, paginated run history.
     *
     * @param  array<string, mixed>  $data  validated filters
     * @return LengthAwarePaginator<int, ProductionRun>
     */
    public function search(array $data): LengthAwarePaginator
    {
        $direction = $data['direction'] ?? 'desc';
        $query = ProductionRun::query()
            ->when((bool) ($data['archived'] ?? false), fn ($builder) => $builder->onlyTrashed()->where('status', 'draft'))
            ->with($this->relations())
            ->orderBy($data['sort'] ?? 'occurred_on', $direction)
            ->orderBy('id', $direction);

        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        if (! empty($data['search'])) {
            $search = trim((string) $data['search']);

            $query->where(function ($builder) use ($search): void {
                $builder->where('run_number', 'like', '%'.$search.'%')
                    ->orWhere('note', 'like', '%'.$search.'%')
                    ->orWhereHas('outputs.product', function ($product) use ($search): void {
                        $product->where(function ($fields) use ($search): void {
                            $fields->where('name', 'like', '%'.$search.'%')->orWhere('sku', 'like', '%'.$search.'%');
                        });
                    });
            });
        }

        if (! empty($data['from'])) {
            $query->whereDate('occurred_on', '>=', $data['from']);
        }

        if (! empty($data['to'])) {
            $query->whereDate('occurred_on', '<=', $data['to']);
        }

        return $query->paginate((int) ($data['per_page'] ?? 25));
    }

    /**
     * Production runs that look duplicated: single-product runs on the same day with the same product and quantity.
     * The oldest of each group is kept as the original; the others are the candidates to remove or reverse.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function duplicates(): Collection
    {
        $runs = ProductionRun::query()
            ->with(['outputs:id,production_run_id,product_id,quantity', 'outputs.product:id,name'])
            ->whereNotIn('status', ['reversed'])
            ->orderBy('id')
            ->get(['id', 'run_number', 'status', 'revision', 'occurred_on', 'created_at']);

        $groups = $runs
            ->filter(fn (ProductionRun $run): bool => $run->outputs->count() === 1)
            ->groupBy(fn (ProductionRun $run): string => substr((string) $run->getRawOriginal('occurred_on'), 0, 10)
                .'|'.$run->outputs->first()->product_id
                .'|'.number_format((float) $run->outputs->first()->quantity, 4, '.', ''))
            ->filter(fn ($group): bool => $group->count() > 1)
            ->map(function ($group): array {
                $first = $group->first();

                return [
                    'date' => substr((string) $first->getRawOriginal('occurred_on'), 0, 10),
                    'product_id' => (int) $first->outputs->first()->product_id,
                    'product' => (string) ($first->outputs->first()->product?->name ?? ''),
                    'quantity' => number_format((float) $first->outputs->first()->quantity, 4, '.', ''),
                    'runs' => $group->map(fn (ProductionRun $run): array => [
                        'id' => $run->id,
                        'run_number' => $run->run_number,
                        'status' => $run->status instanceof \BackedEnum ? $run->status->value : (string) $run->status,
                        'revision' => (int) $run->revision,
                        'created_at' => $run->created_at?->toDateTimeString(),
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('date')
            ->values();

        return $groups;
    }
}
