<?php

namespace App\Services\Production\Runs;

use App\Exceptions\SafeValidationException;
use App\Models\Product;
use App\Models\ProductionRun;

/**
 * Guards and lookups shared by production run operations.
 */
class ProductionRunGuards
{
    /**
     * Reject Draft mutation after Posting.
     */
    /**
     * One product is never produced twice in a day in the same quantity: that is almost always an entry typed
     * twice. A different quantity for the same product and day is allowed.
     *
     * @param  list<array<string, mixed>>  $outputs
     */
    public function guardDuplicate(
        ProductionRun $run,
        array $outputs,
        string $occurredOn,
    ): void {
        foreach ($outputs as $output) {
            $existing = ProductionRun::query()
                ->whereKeyNot($run->id)
                ->whereDate('occurred_on', $occurredOn)
                ->whereNotIn('status', ['reversed'])
                ->whereHas('outputs', fn ($query) => $query
                    ->where('product_id', (int) $output['product_id'])
                    ->where('quantity', number_format((float) $output['quantity'], 4, '.', '')))
                ->first(['run_number']);

            if ($existing) {
                throw SafeValidationException::forField(
                    'outputs',
                    'production_run_duplicate',
                    ['run' => (string) $existing->run_number],
                );
            }
        }
    }

    public function guardDraft(
        ProductionRun $run,
    ): void {
        if (! $run->isDraft()) {
            throw SafeValidationException::forField(
                'run',
                'production_run_not_draft',
            );
        }
    }

    /**
     * Reject stale browser writes.
     */
    public function guardRevision(
        ProductionRun $run,
        int $expectedRevision,
    ): void {
        if (
            $run->revision !==
            $expectedRevision
        ) {
            throw SafeValidationException::forField(
                'run',
                'production_run_revision_conflict',
            );
        }
    }

    /**
     * Return relations required for Posting and Preview.
     *
     * @return list<string>
     */
    public function productionRelations(): array
    {
        return [
            'outputs.product',
            'outputs.warehouse',
            'outputs.recipe',
            'outputs.materials.rawMaterial',
            'outputs.materials.warehouse',
        ];
    }

    /**
     * Reload the complete Production Run read model.
     */
    public function loadRun(
        ProductionRun $run,
    ): ProductionRun {
        return $run
            ->refresh()
            ->load([
                'createdBy:id,name',
                'postedBy:id,name',
                'reversedBy:id,name',
                'outputs.product',
                'outputs.warehouse',
                'outputs.recipe',
                'outputs.postedMovement',
                'outputs.reversedBy:id,name',
                'outputs.materials.rawMaterial',
                'outputs.materials.warehouse',
            ]);
    }
}
