<?php

namespace App\Services\Production;

use App\Enums\ProductionRunStatus;
use App\Events\ProductionRecorded;
use App\Events\ProductionRunPosted;
use App\Models\Product;
use App\Models\ProductionRecipeUsage;
use App\Models\ProductionRun;
use App\Services\Production\Runs\ProductionRunGuards;
use App\Services\Production\Runs\ProductionRunOutputs;
use App\Services\Production\Runs\ProductionRunPreviewBuilder;
use App\Services\Production\Runs\ProductionRunReversal;
use App\Support\ProductionSuggestion;
use Illuminate\Support\Facades\DB;

class ProductionRunService
{
    public function __construct(
        private readonly ProductionRunNumberGenerator $numbers,
        private readonly ProductionSuggestion $suggestions,
        private readonly ProductionRunStockService $stock,
    ) {}

    /**
     * Create one editable Production Draft.
     *
     * @param  array<string, mixed>  $data
     */
    public function createDraft(
        array $data,
        int $actorId,
    ): ProductionRun {
        return DB::transaction(
            function () use (
                $data,
                $actorId,
            ): ProductionRun {
                $run =
                    ProductionRun::create([
                        'run_number' => $this->numbers->next(),

                        'occurred_on' => $data['occurred_on'],

                        'status' => ProductionRunStatus::Draft,

                        'revision' => 1,

                        'note' => $data['note']
                            ?? null,

                        'created_by' => $actorId,
                    ]);

                app(ProductionRunOutputs::class)->replaceDraftOutputs(
                    $run,
                    $data['outputs'],
                    (string) $data['occurred_on'],
                );

                return $this->loadRun(
                    $run,
                );
            },
            3,
        );
    }

    /**
     * Replace all editable Production Draft contents.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateDraft(
        ProductionRun $run,
        array $data,
    ): ProductionRun {
        return DB::transaction(
            function () use (
                $run,
                $data,
            ): ProductionRun {
                $locked =
                    ProductionRun::query()
                        ->lockForUpdate()
                        ->findOrFail(
                            $run->id,
                        );

                $this->guardDraft(
                    $locked,
                );

                $this->guardRevision(
                    $locked,
                    (int) $data['expected_revision'],
                );

                app(ProductionRunOutputs::class)->replaceDraftOutputs(
                    $locked,
                    $data['outputs'],
                    (string) $data['occurred_on'],
                );

                $locked->forceFill([
                    'occurred_on' => $data['occurred_on'],

                    'note' => $data['note']
                        ?? null,

                    'revision' => $locked->revision
                        + 1,
                ])->save();

                return $this->loadRun(
                    $locked,
                );
            },
            3,
        );
    }

    /**
     * Soft-delete an unposted Production Draft.
     */
    public function deleteDraft(
        ProductionRun $run,
        int $expectedRevision,
    ): void {
        DB::transaction(
            function () use (
                $run,
                $expectedRevision,
            ): void {
                $locked =
                    ProductionRun::query()
                        ->lockForUpdate()
                        ->findOrFail(
                            $run->id,
                        );

                $this->guardDraft(
                    $locked,
                );

                $this->guardRevision(
                    $locked,
                    $expectedRevision,
                );

                $locked->delete();
            },
            3,
        );
    }

    /**
     * Restore one archived Production Draft.
     */
    public function restoreDraft(int $runId): ProductionRun
    {
        return DB::transaction(function () use ($runId): ProductionRun {
            $run = ProductionRun::onlyTrashed()
                ->lockForUpdate()
                ->findOrFail($runId);

            $this->guardDraft($run);
            $run->restore();

            return $this->loadRun($run);
        }, 3);
    }

    /**
     * Permanently delete one archived Production Draft and its child rows.
     */
    public function forceDeleteDraft(
        int $runId,
        int $expectedRevision,
    ): void {
        DB::transaction(function () use ($runId, $expectedRevision): void {
            $run = ProductionRun::onlyTrashed()
                ->lockForUpdate()
                ->findOrFail($runId);

            $this->guardDraft($run);
            $this->guardRevision($run, $expectedRevision);
            $run->forceDelete();
        }, 3);
    }

    /**
     * Preview actual Inventory consumption and optional Recipe suggestions.
     *
     * @return array<string, mixed>
     */
    public function preview(
        ProductionRun $run,
    ): array {
        return app(ProductionRunPreviewBuilder::class)->preview($run);
    }

    /**
     * Post authoritative actual consumption to Inventory atomically.
     *
     * Recipe suggestions never determine the stock quantities moved here.
     */
    public function post(
        ProductionRun $run,
        int $expectedRevision,
        int $actorId,
    ): ProductionRun {
        return DB::transaction(
            function () use (
                $run,
                $expectedRevision,
                $actorId,
            ): ProductionRun {
                $locked =
                    ProductionRun::query()
                        ->lockForUpdate()
                        ->findOrFail(
                            $run->id,
                        );

                $this->guardDraft(
                    $locked,
                );

                $this->guardRevision(
                    $locked,
                    $expectedRevision,
                );

                $locked->load(
                    $this->productionRelations(),
                );

                $movements =
                    $this->stock->post(
                        $locked,
                        $actorId,
                    );

                foreach (
                    $locked->outputs as $output
                ) {
                    $movement =
                        $movements[$output->id];

                    if (
                        $output
                            ->production_recipe_id !==
                            null
                            && $output
                                ->recipe_snapshot !==
                                null
                    ) {
                        ProductionRecipeUsage::create([
                            'production_movement_id' => $movement->id,

                            'production_recipe_id' => $output
                                ->production_recipe_id,

                            'snapshot' => $output
                                ->recipe_snapshot,
                        ]);
                    }

                    $output->forceFill([
                        'posted_movement_id' => $movement->id,
                    ])->save();

                    ProductionRecorded::dispatch(
                        (int) $locked
                            ->organization_id,
                        $output->product_id,
                        $movement->id,
                        $output
                            ->production_recipe_id
                            !== null
                            ? (int) $output
                                ->production_recipe_id
                            : null,
                        isset(
                            $output
                                ->recipe_snapshot['recipe_version'],
                        )
                            ? (int) $output
                                ->recipe_snapshot['recipe_version']
                            : null,
                        $actorId,
                    );
                }

                $locked->forceFill([
                    'status' => ProductionRunStatus::Posted,

                    'posted_by' => $actorId,

                    'posted_at' => now(),

                    'revision' => $locked->revision
                        + 1,
                ])->save();

                ProductionRunPosted::dispatch(
                    (int) $locked
                        ->organization_id,
                    $locked->id,
                    $locked->run_number,
                    $locked->outputs->count(),
                    $actorId,
                );

                return $this->loadRun(
                    $locked,
                );
            },
            3,
        );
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
        return app(ProductionRunReversal::class)->reverseRun($run, $expectedRevision, $reason, $actorId);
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
        return app(ProductionRunReversal::class)->reverseOutput($run, $outputId, $expectedRevision, $reason, $actorId);
    }

    /**
     * Reject Draft mutation after Posting.
     */
    /**
     * One product is never produced twice in a day in the same quantity: that is almost always an entry typed
     * twice. A different quantity for the same product and day is allowed.
     *
     * @param  list<array<string, mixed>>  $outputs
     */
    private function guardDuplicate(
        ProductionRun $run,
        array $outputs,
        string $occurredOn,
    ): void {
        app(ProductionRunGuards::class)->guardDuplicate($run, $outputs, $occurredOn);
    }

    private function guardDraft(
        ProductionRun $run,
    ): void {
        app(ProductionRunGuards::class)->guardDraft($run);
    }

    /**
     * Reject stale browser writes.
     */
    private function guardRevision(
        ProductionRun $run,
        int $expectedRevision,
    ): void {
        app(ProductionRunGuards::class)->guardRevision($run, $expectedRevision);
    }

    /**
     * Return relations required for Posting and Preview.
     *
     * @return list<string>
     */
    private function productionRelations(): array
    {
        return app(ProductionRunGuards::class)->productionRelations();
    }

    /**
     * Reload the complete Production Run read model.
     */
    private function loadRun(
        ProductionRun $run,
    ): ProductionRun {
        return app(ProductionRunGuards::class)->loadRun($run);
    }
}
