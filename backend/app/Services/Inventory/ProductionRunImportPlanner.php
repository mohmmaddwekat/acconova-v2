<?php

namespace App\Services\Inventory;

use App\Http\Requests\SaveProductionRunRequest;
use App\Models\Product;
use App\Models\ProductionRun;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

class ProductionRunImportPlanner
{
    /**
     * Group the rows into runs, check every run on its own and report errors by row.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{summary: array<string, mixed>, create: list<array<string, mixed>>}
     */
    public function plan(Collection $rows): array
    {
        $warehouses = Warehouse::query()->get(['id', 'code', 'name']);
        $products = Product::query()->get(['id', 'sku'])->keyBy(fn (Product $product): string => mb_strtolower(trim((string) $product->sku)));
        $existing = ProductionRun::query()->get(['run_number', 'note']);
        $today = CarbonImmutable::today()->toDateString();

        $find = function (string $value) use ($warehouses): ?int {
            $value = mb_strtolower(trim($value));

            return $warehouses->first(fn (Warehouse $warehouse): bool => mb_strtolower($warehouse->code) === $value || mb_strtolower(trim($warehouse->name)) === $value)?->id;
        };

        $groups = [];
        $errors = [];

        foreach ($rows->values() as $index => $row) {
            $number = $index + 2;
            $ref = trim((string) ($row['run_ref'] ?? ''));

            if ($ref === '') {
                $errors[] = ['row' => $number, 'message' => 'The run reference is required to group the lines of one run.', 'code' => 'invalid'];

                continue;
            }

            $groups[$ref][] = ['row' => $number, 'data' => $row];
        }

        $create = [];
        $validRows = 0;
        $duplicateRows = 0;
        $errorRows = count($errors);

        foreach ($groups as $ref => $lines) {
            $lineCount = count($lines);
            $isDuplicate = $existing->contains(fn (ProductionRun $run): bool => mb_strtolower($run->run_number) === mb_strtolower($ref)
                || str_contains((string) $run->note, '[import:'.$ref.']'));

            if ($isDuplicate) {
                $duplicateRows += $lineCount;
                $errors[] = ['row' => $lines[0]['row'], 'message' => "Run {$ref} was already imported or exists.", 'code' => 'duplicate'];

                continue;
            }

            $problems = [];
            $outputs = [];
            $date = trim((string) ($lines[0]['data']['date'] ?? ''));
            $note = trim((string) ($lines[0]['data']['note'] ?? ''));

            foreach ($lines as $line) {
                $data = $line['data'];
                $number = $line['row'];
                $sku = mb_strtolower(trim((string) ($data['output_sku'] ?? '')));
                $material = mb_strtolower(trim((string) ($data['material_sku'] ?? '')));
                $outputWarehouse = $find((string) ($data['output_warehouse'] ?? ''));
                $materialWarehouse = $find((string) ($data['material_warehouse'] ?? '')) ?? $outputWarehouse;

                if (! $products->has($sku)) {
                    $problems[] = ['row' => $number, 'message' => 'Unknown output product SKU.'];
                }

                if (! $products->has($material)) {
                    $problems[] = ['row' => $number, 'message' => 'Unknown material product SKU.'];
                }

                if ($outputWarehouse === null) {
                    $problems[] = ['row' => $number, 'message' => 'Unknown output warehouse (use its code or name).'];
                }

                if ($materialWarehouse === null) {
                    $problems[] = ['row' => $number, 'message' => 'Unknown material warehouse (use its code or name).'];
                }

                if ($problems !== []) {
                    continue;
                }

                $key = $products->get($sku)->id;
                $outputs[$key] ??= [
                    'product_id' => $key, 'warehouse_id' => $outputWarehouse, 'quantity' => trim((string) ($data['output_quantity'] ?? '')),
                    'materials' => [],
                ];
                $outputs[$key]['materials'][] = [
                    'raw_material_id' => $products->get($material)->id, 'warehouse_id' => $materialWarehouse,
                    'actual_quantity' => trim((string) ($data['material_quantity'] ?? '')),
                ];
            }

            $payload = [
                'occurred_on' => $date,
                'note' => trim(($note !== '' ? $note.' ' : '').'[import:'.$ref.']'),
                'outputs' => array_values($outputs),
            ];

            if ($problems === []) {
                $validator = Validator::make($payload, (new SaveProductionRunRequest)->rules());

                foreach ($validator->errors()->all() as $message) {
                    $problems[] = ['row' => $lines[0]['row'], 'message' => $message];
                }

                if ($date !== '' && $date > $today) {
                    $problems[] = ['row' => $lines[0]['row'], 'message' => 'The date cannot be in the future.'];
                }
            }

            if ($problems !== []) {
                $errorRows += $lineCount;

                foreach ($problems as $problem) {
                    $errors[] = [...$problem, 'code' => 'invalid'];
                }

                continue;
            }

            $validRows += $lineCount;
            $create[] = $payload;
        }

        return [
            'summary' => [
                'total_rows' => $rows->count(), 'valid_rows' => $validRows,
                'duplicate_rows' => $duplicateRows, 'error_rows' => $errorRows, 'errors' => array_slice($errors, 0, 100),
            ],
            'create' => $create,
        ];
    }
}
