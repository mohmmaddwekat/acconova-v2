<?php

namespace App\Queries\Production;

use App\Models\ProductionRun;

class ProductionRunExportQuery
{
    /**
     * One row per material of each output of each run, newest first.
     *
     * @return list<list<mixed>>
     */
    public function rows(): array
    {
        $rows = [];

        foreach (ProductionRun::query()->with(['outputs.product', 'outputs.warehouse', 'outputs.materials.rawMaterial', 'outputs.materials.warehouse'])->orderByDesc('occurred_on')->orderByDesc('id')->get() as $run) {
            foreach ($run->outputs as $output) {
                foreach ($output->materials as $material) {
                    $rows[] = [
                        $run->run_number, substr((string) $run->occurred_on, 0, 10), (string) ($run->status->value ?? $run->status), $run->note,
                        $output->product?->sku, $output->product?->name, $output->warehouse?->name, (string) $output->quantity,
                        $material->rawMaterial?->sku, $material->rawMaterial?->name, $material->warehouse?->name, (string) $material->actual_quantity,
                    ];
                }
            }
        }

        return $rows;
    }
}
