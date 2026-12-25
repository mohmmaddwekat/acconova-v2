<?php

namespace App\Services\Production\Runs;

use App\Enums\ProductionRunStatus;
use App\Events\ProductionRunReversed;
use App\Exceptions\SafeValidationException;
use App\Models\Product;
use App\Models\ProductionRun;
use App\Models\ProductionRunOutput;
use App\Services\Production\ProductionRunStockService;
use Illuminate\Support\Facades\DB;

/**
 * Reverses whole runs or single outputs after posting.
 */
class ProductionRunReversal
{
    /**
     * Restrict reversal to Posted or Partially Reversed runs.
     */
    public function guardReversibleRun(
        ProductionRun $run,
    ): void {
        if (! $run->hasPostedInventory()) {
            throw SafeValidationException::forField(
                'run',
                'production_run_must_be_posted',
            );
        }
    }

    /**
     * Reverse every still-active output atomically.
     */
    public function reverseRun(
        ProductionRun $run,
        int $expectedRevision,
        string $reason,
        int $actorId,
    ): ProductionRun {
        return DB::transaction(
            function () use (
                $run,
                $expectedRevision,
                $reason,
                $actorId,
            ): ProductionRun {
                $locked =
                    ProductionRun::query()
                        ->lockForUpdate()
                        ->findOrFail(
                            $run->id,
                        );

                $this->guardReversibleRun(
                    $locked,
                );

                app(ProductionRunGuards::class)->guardRevision(
                    $locked,
                    $expectedRevision,
                );

                $locked->load(
                    app(ProductionRunGuards::class)->productionRelations(),
                );

                $outputs =
                    $locked
                        ->outputs
                        ->filter(
                            fn (
                                ProductionRunOutput $output,
                            ): bool => ! $output->isReversed(),
                        )
                        ->values();

                if ($outputs->isEmpty()) {
                    throw SafeValidationException::forField(
                        'run',
                        'production_run_already_reversed',
                    );
                }

                app(ProductionRunStockService::class)->reverseOutputs(
                    $locked,
                    $outputs,
                    $reason,
                    $actorId,
                );

                foreach (
                    $outputs as $output
                ) {
                    app(ProductionRunOutputs::class)->markOutputReversed(
                        $locked,
                        $output,
                        $reason,
                        $actorId,
                    );
                }

                $locked->forceFill([
                    'status' => ProductionRunStatus::Reversed,

                    'reversed_by' => $actorId,

                    'reversed_at' => now(),

                    'reversal_reason' => $reason,

                    'revision' => $locked->revision
                        + 1,
                ])->save();

                ProductionRunReversed::dispatch(
                    (int) $locked
                        ->organization_id,
                    $locked->id,
                    $locked->run_number,
                    $reason,
                    $actorId,
                );

                return app(ProductionRunGuards::class)->loadRun(
                    $locked,
                );
            },
            3,
        );
    }

    /**
     * Reverse one incorrect finished Product independently.
     */
    public function reverseOutput(
        ProductionRun $run,
        int $outputId,
        int $expectedRevision,
        string $reason,
        int $actorId,
    ): ProductionRun {
        return DB::transaction(
            function () use (
                $run,
                $outputId,
                $expectedRevision,
                $reason,
                $actorId,
            ): ProductionRun {
                $locked =
                    ProductionRun::query()
                        ->lockForUpdate()
                        ->findOrFail(
                            $run->id,
                        );

                $this->guardReversibleRun(
                    $locked,
                );

                app(ProductionRunGuards::class)->guardRevision(
                    $locked,
                    $expectedRevision,
                );

                $output =
                    ProductionRunOutput::query()
                        ->where(
                            'production_run_id',
                            $locked->id,
                        )
                        ->with([
                            'product',
                            'warehouse',
                            'materials.rawMaterial',
                            'materials.warehouse',
                        ])
                        ->lockForUpdate()
                        ->findOrFail(
                            $outputId,
                        );

                if ($output->isReversed()) {
                    throw SafeValidationException::forField(
                        'output',
                        'production_run_output_already_reversed',
                    );
                }

                app(ProductionRunStockService::class)->reverseOutputs(
                    $locked,
                    collect([
                        $output,
                    ]),
                    $reason,
                    $actorId,
                );

                app(ProductionRunOutputs::class)->markOutputReversed(
                    $locked,
                    $output,
                    $reason,
                    $actorId,
                );

                $remaining =
                    ProductionRunOutput::query()
                        ->where(
                            'production_run_id',
                            $locked->id,
                        )
                        ->whereNull(
                            'reversed_at',
                        )
                        ->count();

                $fullyReversed =
                    $remaining ===
                    0;

                $locked->forceFill([
                    'status' => $fullyReversed
                        ? ProductionRunStatus::Reversed
                        : ProductionRunStatus::PartiallyReversed,

                    'reversed_by' => $fullyReversed
                        ? $actorId
                        : null,

                    'reversed_at' => $fullyReversed
                        ? now()
                        : null,

                    'reversal_reason' => $fullyReversed
                        ? $reason
                        : null,

                    'revision' => $locked->revision
                        + 1,
                ])->save();

                if ($fullyReversed) {
                    ProductionRunReversed::dispatch(
                        (int) $locked
                            ->organization_id,
                        $locked->id,
                        $locked->run_number,
                        $reason,
                        $actorId,
                    );
                }

                return app(ProductionRunGuards::class)->loadRun(
                    $locked,
                );
            },
            3,
        );
    }
}
