<?php

namespace App\Services\Operations;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates stock batches.
 */
class BatchWriter
{
    public function __construct(private readonly CommercialRecordGuards $guards) {}

    public function create(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'warehouse_id' => ['nullable', 'integer'],
            'supplier_party_id' => ['nullable', 'integer'],
            'lot_code' => ['required', 'string', 'max:160'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'manufactured_on' => ['nullable', 'date_format:Y-m-d'],
            'expiry_date' => [
                'nullable',
                'date_format:Y-m-d',
            ],
            'status' => [
                'nullable',
                Rule::in([
                    'available',
                    'quarantine',
                    'depleted',
                    'expired',
                    'recalled',
                ]),
            ],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->guards->assertTenantRecord(
            'products',
            (int) $data['product_id'],
            $organizationId,
        );

        $batchProduct = Product::query()
            ->findOrFail(
                (int) $data['product_id'],
            );

        if (! $batchProduct->isInventoryEligible()) {
            throw ValidationException::withMessages([
                'product_id' => [
                    'Batch tracking can only be used with physical inventory products.',
                ],
            ]);
        }

        if (
            ! empty($data['manufactured_on'])
            && ! empty($data['expiry_date'])
            && $data['expiry_date']
                < $data['manufactured_on']
        ) {
            throw ValidationException::withMessages([
                'expiry_date' => [
                    'Expiry date cannot be before the manufacturing date.',
                ],
            ]);
        }

        if (! empty($data['warehouse_id'])) {
            $this->guards->assertTenantRecord(
                'warehouses',
                (int) $data['warehouse_id'],
                $organizationId,
            );
        }

        if (! empty($data['supplier_party_id'])) {
            $this->guards->assertPartyRole(
                (int) $data['supplier_party_id'],
                'supplier',
            );
        }

        $duplicate = DB::table('inventory_batches')
            ->where('organization_id', $organizationId)
            ->where('product_id', (int) $data['product_id'])
            ->where('lot_code', $data['lot_code'])
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'lot_code' => [
                    'This lot code already exists for the selected product.',
                ],
            ]);
        }

        $id = DB::table('inventory_batches')->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'status' => $data['status'] ?? 'available',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $batch = DB::table('inventory_batches')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->first();

        if ($batch) {
            $batch->quantity = number_format(
                (float) $batch->quantity,
                4,
                '.',
                '',
            );
        }

        return $batch;
    }

    public function update(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'available',
                    'quarantine',
                    'depleted',
                    'expired',
                    'recalled',
                ]),
            ],
            'quantity' => ['nullable', 'numeric', 'min:0'],
        ]);

        $current = DB::table('inventory_batches')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();

        abort_unless($current, 404);

        $batchTransitions = [
            'available' => [
                'quarantine',
                'depleted',
                'expired',
                'recalled',
            ],
            'quarantine' => [
                'available',
                'depleted',
                'expired',
                'recalled',
            ],
            'recalled' => [
                'available',
                'quarantine',
                'depleted',
                'expired',
            ],
            'depleted' => [
                'available',
                'quarantine',
            ],
            'expired' => [],
        ];

        if (
            $data['status'] !== $current->status
            && ! in_array(
                $data['status'],
                $batchTransitions[
                    $current->status
                ] ?? [],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'This batch status transition is not allowed.',
                ],
            ]);
        }

        $quantity = array_key_exists(
            'quantity',
            $data,
        )
            ? (float) $data['quantity']
            : (float) $current->quantity;

        if (
            $data['status'] === 'available'
            && $current->expiry_date
            && $current->expiry_date
                < now()->toDateString()
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'An expired batch cannot be made available.',
                ],
            ]);
        }

        if (
            $current->status === 'depleted'
            && $data['status'] === 'available'
            && $quantity <= 0.00005
        ) {
            throw ValidationException::withMessages([
                'quantity' => [
                    'Increase the batch quantity before making a depleted batch available again.',
                ],
            ]);
        }

        $status =
            $data['status'] === 'available'
            && $quantity <= 0.00005
                ? 'depleted'
                : $data['status'];

        DB::table('inventory_batches')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->update([
                'status' => $status,
                ...(
                    array_key_exists('quantity', $data)
                        ? [
                            'quantity' => $data['quantity'],
                        ]
                        : []
                ),
                'updated_at' => now(),
            ]);

        $batch = DB::table('inventory_batches')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();

        if ($batch) {
            $batch->quantity = number_format(
                (float) $batch->quantity,
                4,
                '.',
                '',
            );
        }

        return $batch;
    }
}
