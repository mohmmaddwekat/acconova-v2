<?php

namespace App\Services\Inventory;

use App\Models\Warehouse;
use Illuminate\Support\Collection;

class WarehouseImportPlanner
{
    /**
     * Work out which rows would create a warehouse and which are invalid or duplicates.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{summary: array<string, mixed>, create: list<string>}
     */
    public function plan(Collection $rows): array
    {
        $known = Warehouse::query()->withTrashed()->get(['name', 'deleted_at'])
            ->mapWithKeys(fn (Warehouse $warehouse): array => [mb_strtolower(trim($warehouse->name)) => $warehouse->deleted_at !== null]);
        $seen = [];
        $create = [];
        $errors = [];
        $duplicates = 0;
        $invalid = 0;

        foreach ($rows->values() as $index => $row) {
            $number = $index + 2;
            $name = trim((string) ($row['name'] ?? $row['warehouse'] ?? $row['warehouse_name'] ?? ''));

            if ($name === '' || mb_strlen($name) > 160) {
                $invalid++;
                $errors[] = ['row' => $number, 'message' => 'The name is required and at most 160 characters.', 'code' => 'invalid'];

                continue;
            }

            $key = mb_strtolower($name);

            if (isset($seen[$key]) || $known->has($key)) {
                $duplicates++;
                $archived = $known->get($key) === true;
                $errors[] = ['row' => $number, 'message' => $archived ? 'A warehouse with this name is archived; restore it instead.' : 'A warehouse with this name already exists.', 'code' => $archived ? 'archived' : 'duplicate'];

                continue;
            }

            $seen[$key] = true;
            $create[] = $name;
        }

        return [
            'summary' => [
                'total_rows' => $rows->count(), 'valid_rows' => count($create),
                'duplicate_rows' => $duplicates, 'error_rows' => $invalid, 'errors' => array_slice($errors, 0, 100),
            ],
            'create' => $create,
        ];
    }
}
