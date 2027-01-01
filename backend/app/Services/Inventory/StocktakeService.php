<?php

namespace App\Services\Inventory;

use App\Exceptions\SafeValidationException;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Stocktake;
use App\Models\StocktakeLine;
use App\Services\Finance\AccountingPeriodService;
use App\Support\InventoryQuantity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Year-end stock count: compare the system quantity with the counted quantity per product and warehouse,
 * keep the count as a draft, and on approval record each difference through the normal stock adjustment.
 */
class StocktakeService
{
    public function __construct(private readonly InventoryStockService $inventory) {}

    public function openDraft(?int $warehouseId): ?Stocktake
    {
        return Stocktake::query()
            ->where('status', Stocktake::STATUS_DRAFT)
            ->where('warehouse_id', $warehouseId)
            ->latest('id')
            ->first();
    }

    /**
     * The count sheet: live balances, with the counted quantities of the draft (if any) filled in.
     *
     * @return array<string, mixed>
     */
    public function sheet(?int $warehouseId): array
    {
        $draft = $this->openDraft($warehouseId);
        $counted = $draft
            ? $draft->lines()->get()->keyBy(fn (StocktakeLine $line): string => $line->product_id.':'.$line->warehouse_id)
            : collect();

        $lines = $this->liveBalances($warehouseId)->map(function (InventoryBalance $balance) use ($counted): array {
            $saved = $counted->get($balance->product_id.':'.$balance->warehouse_id);

            return $this->line(
                $balance->product,
                $balance->warehouse,
                (string) $balance->on_hand,
                $saved?->counted_quantity,
                (string) ($balance->product?->cost_price ?? '0'),
            );
        })->values();

        return [
            'stocktake' => $draft ? $this->header($draft) : null,
            'lines' => $lines->all(),
            'totals' => $this->totals($lines),
        ];
    }

    /**
     * Save the counted quantities as the draft for this warehouse scope (all warehouses when null).
     *
     * @param  list<array{product_id: int, warehouse_id: int, counted: string|null}>  $counts
     */
    public function saveDraft(?int $warehouseId, string $countDate, ?string $note, array $counts, int $actorId): Stocktake
    {
        if (CarbonImmutable::parse($countDate)->isAfter(CarbonImmutable::today())) {
            throw SafeValidationException::forField('count_date', 'stocktake_future_date');
        }

        return DB::transaction(function () use ($warehouseId, $countDate, $note, $counts, $actorId): Stocktake {
            $draft = $this->openDraft($warehouseId) ?? new Stocktake(['status' => Stocktake::STATUS_DRAFT, 'created_by' => $actorId, 'warehouse_id' => $warehouseId]);
            $draft->count_date = $countDate;
            $draft->note = $note;
            $draft->save();

            $balances = $this->liveBalances($warehouseId)->keyBy(fn (InventoryBalance $balance): string => $balance->product_id.':'.$balance->warehouse_id);
            $draft->lines()->delete();

            foreach ($counts as $count) {
                $balance = $balances->get($count['product_id'].':'.$count['warehouse_id']);

                if ($balance === null || $count['counted'] === null) {
                    continue;
                }

                $draft->lines()->create([
                    'product_id' => $balance->product_id,
                    'warehouse_id' => $balance->warehouse_id,
                    'system_quantity' => $balance->on_hand,
                    'counted_quantity' => $count['counted'],
                    'unit_cost' => $balance->product?->cost_price ?? 0,
                ]);
            }

            return $draft;
        });
    }

    /**
     * Approve the count once: each difference becomes a stock adjustment, and the result is kept as the archive.
     */
    public function approve(Stocktake $stocktake, int $actorId): Stocktake
    {
        return DB::transaction(function () use ($stocktake, $actorId): Stocktake {
            $locked = Stocktake::query()->lockForUpdate()->findOrFail($stocktake->id);

            if ($locked->status !== Stocktake::STATUS_DRAFT) {
                throw SafeValidationException::forField('stocktake', 'stocktake_already_approved');
            }

            $periods = app(AccountingPeriodService::class);
            $periods->assertOpen($locked->count_date);
            $periods->assertOpen(today());
            $expected = $this->liveBalances($locked->warehouse_id)
                ->map(fn ($balance) => $balance->product_id.':'.$balance->warehouse_id)->sort()->values();
            $lines = $locked->lines()->with('product')->orderBy('id')->get();
            $counted = $lines->map(fn ($line) => $line->product_id.':'.$line->warehouse_id)->sort()->values();
            $note = __('feedback.stocktake_adjustment_note', ['date' => $locked->count_date->toDateString()]);
            $rows = [];

            foreach ($lines as $line) {
                $balance = InventoryBalance::query()
                    ->where('product_id', $line->product_id)
                    ->where('warehouse_id', $line->warehouse_id)
                    ->first();
                $current = InventoryQuantity::toUnits($balance?->on_hand ?? '0');
                $delta = InventoryQuantity::toUnits($line->counted_quantity) - $current;

                if ($delta !== 0 && $line->product instanceof Product) {
                    $this->inventory->adjustStock($line->product, $line->warehouse_id, InventoryQuantity::fromUnits($delta), $note, $actorId);
                    $line->stock_movement_id = StockMovement::query()
                        ->where('product_id', $line->product_id)
                        ->where('warehouse_id', $line->warehouse_id)
                        ->latest('id')
                        ->value('id');
                }

                $line->system_quantity = InventoryQuantity::fromUnits($current);
                $line->save();
                $rows[] = $this->line($line->product, null, $line->system_quantity, $line->counted_quantity, $line->unit_cost);
            }

            $totals = $this->totals(collect($rows));
            $locked->forceFill([
                'status' => Stocktake::STATUS_APPROVED,
                'complete_count' => $expected->isNotEmpty() && $expected->all() === $counted->all(),
                'system_value' => $totals['system_value'],
                'counted_value' => $totals['counted_value'],
                'difference_value' => $totals['difference_value'],
                'approved_by' => $actorId,
                'approved_at' => now(),
            ])->save();

            return $locked;
        });
    }

    /**
     * An archived (approved) count with its lines.
     *
     * @return array<string, mixed>
     */
    public function archived(Stocktake $stocktake): array
    {
        $lines = $stocktake->lines()->with(['product', 'warehouse'])->orderBy('id')->get()
            ->map(fn (StocktakeLine $line): array => $this->line($line->product, $line->warehouse, $line->system_quantity, $line->counted_quantity, $line->unit_cost))
            ->values();

        return [
            'stocktake' => $this->header($stocktake),
            'lines' => $lines->all(),
            'totals' => $this->totals($lines),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function archive(): array
    {
        return Stocktake::query()
            ->where('status', Stocktake::STATUS_APPROVED)
            ->with('warehouse')
            ->latest('approved_at')
            ->limit(100)
            ->get()
            ->map(fn (Stocktake $stocktake): array => $this->header($stocktake))
            ->all();
    }

    /**
     * @return Collection<int, InventoryBalance>
     */
    private function liveBalances(?int $warehouseId): Collection
    {
        return InventoryBalance::query()
            ->with(['product', 'warehouse'])
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->whereHas('warehouse', fn ($query) => $query->withoutTrashed())
            ->whereHas('product', fn ($query) => $query->withoutTrashed()->where('track_inventory', true)->whereIn('type', ['product', 'raw_material']))
            ->get()
            ->sortBy(fn (InventoryBalance $balance): string => mb_strtolower(($balance->product?->name ?? '').'|'.($balance->warehouse?->name ?? '')))
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function line(?Product $product, mixed $warehouse, string $system, ?string $counted, string $unitCost): array
    {
        $systemUnits = InventoryQuantity::toUnits($system);
        $countedUnits = $counted === null ? null : InventoryQuantity::toUnits($counted);
        $difference = $countedUnits === null ? null : $countedUnits - $systemUnits;
        $cost = (float) $unitCost;

        return [
            'product_id' => $product?->id,
            'warehouse_id' => $warehouse?->id,
            'name' => $product?->name,
            'sku' => $product?->sku,
            'unit' => $product?->unit,
            'warehouse' => $warehouse?->name,
            'system_quantity' => (float) $system,
            'counted_quantity' => $counted === null ? null : (float) $counted,
            'difference' => $difference === null ? null : $difference / 10000,
            'unit_cost' => $cost,
            'system_value' => round($systemUnits / 10000 * $cost, 2),
            'difference_value' => $difference === null ? null : round($difference / 10000 * $cost, 2),
        ];
    }

    /**
     * Uncounted lines are treated as equal to the system quantity, so only counted lines move the difference.
     *
     * @param  Collection<int, array<string, mixed>>  $lines
     * @return array<string, float|int>
     */
    private function totals(Collection $lines): array
    {
        $system = round((float) $lines->sum('system_value'), 2);
        $difference = round((float) $lines->sum(fn (array $line): float => (float) ($line['difference_value'] ?? 0)), 2);

        return [
            'lines' => $lines->count(),
            'counted_lines' => $lines->whereNotNull('counted_quantity')->count(),
            'with_difference' => $lines->filter(fn (array $line): bool => ($line['difference'] ?? 0) != 0)->count(),
            'system_value' => $system,
            'counted_value' => round($system + $difference, 2),
            'difference_value' => $difference,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function header(Stocktake $stocktake): array
    {
        return [
            'id' => $stocktake->id,
            'status' => $stocktake->status,
            'count_date' => $stocktake->count_date->toDateString(),
            'warehouse_id' => $stocktake->warehouse_id,
            'warehouse' => $stocktake->warehouse?->name,
            'note' => $stocktake->note,
            'system_value' => $stocktake->system_value === null ? null : (float) $stocktake->system_value,
            'counted_value' => $stocktake->counted_value === null ? null : (float) $stocktake->counted_value,
            'difference_value' => $stocktake->difference_value === null ? null : (float) $stocktake->difference_value,
            'approved_at' => $stocktake->approved_at?->toIso8601String(),
        ];
    }
}
