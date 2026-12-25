<?php

namespace App\Services\Operations;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates serial-number records.
 */
class SerialNumberWriter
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
            'customer_party_id' => ['nullable', 'integer'],
            'source_purchase_document_id' => ['nullable', 'integer'],
            'source_sale_document_id' => ['nullable', 'integer'],
            'serial_number' => [
                'required',
                'string',
                'max:180',
                Rule::unique('inventory_serials', 'serial_number')
                    ->where(
                        'organization_id',
                        $organizationId,
                    ),
            ],
            'status' => [
                'nullable',
                Rule::in([
                    'in_stock',
                    'reserved',
                    'sold',
                    'returned',
                    'service',
                    'scrapped',
                ]),
            ],
            'received_on' => ['nullable', 'date_format:Y-m-d'],
            'sold_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->guards->assertTenantRecord(
            'products',
            (int) $data['product_id'],
            $organizationId,
        );

        $serialProduct = Product::query()
            ->findOrFail(
                (int) $data['product_id'],
            );

        if (! $serialProduct->isInventoryEligible()) {
            throw ValidationException::withMessages([
                'product_id' => [
                    'Serial numbers can only be assigned to physical inventory products.',
                ],
            ]);
        }

        if (! empty($data['supplier_party_id'])) {
            $this->guards->assertPartyRole(
                (int) $data['supplier_party_id'],
                'supplier',
            );
        }

        if (! empty($data['customer_party_id'])) {
            $this->guards->assertPartyRole(
                (int) $data['customer_party_id'],
                'customer',
            );
        }

        if (! empty($data['warehouse_id'])) {
            $this->guards->assertTenantRecord(
                'warehouses',
                (int) $data['warehouse_id'],
                $organizationId,
            );
        }

        if (! empty($data['source_purchase_document_id'])) {
            $purchase = $this->guards->financialDocument(
                (int) $data['source_purchase_document_id'],
                $organizationId,
                'purchase_invoice',
            );

            $this->guards->assertTraceableDocumentStatus(
                $purchase,
                'source_purchase_document_id',
            );

            if (
                ! empty($data['supplier_party_id'])
                && (int) $purchase->party_id
                    !== (int) $data['supplier_party_id']
            ) {
                throw ValidationException::withMessages([
                    'source_purchase_document_id' => [
                        'The purchase invoice must belong to the selected supplier.',
                    ],
                ]);
            }

            $this->guards->assertDocumentContainsProduct(
                (int) $purchase->id,
                (int) $data['product_id'],
                'source_purchase_document_id',
                'The serial product must appear on the selected purchase invoice.',
            );
        }

        if (! empty($data['source_sale_document_id'])) {
            $sale = $this->guards->financialDocument(
                (int) $data['source_sale_document_id'],
                $organizationId,
                'sale_invoice',
            );

            $this->guards->assertTraceableDocumentStatus(
                $sale,
                'source_sale_document_id',
            );

            if (
                ! empty($data['customer_party_id'])
                && (int) $sale->party_id
                    !== (int) $data['customer_party_id']
            ) {
                throw ValidationException::withMessages([
                    'source_sale_document_id' => [
                        'The sales invoice must belong to the selected customer.',
                    ],
                ]);
            }

            $this->guards->assertDocumentContainsProduct(
                (int) $sale->id,
                (int) $data['product_id'],
                'source_sale_document_id',
                'The serial product must appear on the selected sales invoice.',
            );
        }

        if (
            ($data['status'] ?? 'in_stock') === 'sold'
            && empty($data['customer_party_id'])
        ) {
            throw ValidationException::withMessages([
                'customer_party_id' => [
                    'A customer is required when a serial number is marked as sold.',
                ],
            ]);
        }

        $id = DB::table('inventory_serials')->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'status' => $data['status'] ?? 'in_stock',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('inventory_serials')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->first();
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
                    'in_stock',
                    'reserved',
                    'sold',
                    'returned',
                    'service',
                    'scrapped',
                ]),
            ],
            'customer_party_id' => ['nullable', 'integer'],
            'source_sale_document_id' => ['nullable', 'integer'],
            'sold_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $current = DB::table('inventory_serials')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();

        abort_unless($current, 404);

        $serialTransitions = [
            'in_stock' => [
                'reserved',
                'sold',
                'service',
                'scrapped',
            ],
            'reserved' => [
                'in_stock',
                'sold',
                'service',
                'scrapped',
            ],
            'sold' => [
                'returned',
                'service',
            ],
            'returned' => [
                'in_stock',
                'service',
                'scrapped',
            ],
            'service' => [
                'in_stock',
                'returned',
                'scrapped',
            ],
            'scrapped' => [],
        ];

        if (
            $data['status'] !== $current->status
            && ! in_array(
                $data['status'],
                $serialTransitions[
                    $current->status
                ] ?? [],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'This serial number status transition is not allowed.',
                ],
            ]);
        }

        foreach (
            [
                ['parties', 'customer_party_id'],
                ['financial_documents', 'source_sale_document_id'],
            ] as [$table, $field]
        ) {
            if (! empty($data[$field])) {
                $this->guards->assertTenantRecord(
                    $table,
                    (int) $data[$field],
                    $organizationId,
                );
            }
        }

        $customerPartyId = array_key_exists(
            'customer_party_id',
            $data,
        )
            ? $data['customer_party_id']
            : $current->customer_party_id;

        $saleDocumentId = array_key_exists(
            'source_sale_document_id',
            $data,
        )
            ? $data['source_sale_document_id']
            : $current->source_sale_document_id;

        if (
            $data['status'] === 'sold'
            && empty($customerPartyId)
        ) {
            throw ValidationException::withMessages([
                'customer_party_id' => [
                    'A customer is required when a serial number is marked as sold.',
                ],
            ]);
        }

        if (! empty($customerPartyId)) {
            $this->guards->assertPartyRole(
                (int) $customerPartyId,
                'customer',
            );
        }

        if (! empty($saleDocumentId)) {
            $sale = $this->guards->financialDocument(
                (int) $saleDocumentId,
                $organizationId,
                'sale_invoice',
            );

            $this->guards->assertTraceableDocumentStatus(
                $sale,
                'source_sale_document_id',
            );

            $this->guards->assertDocumentContainsProduct(
                (int) $sale->id,
                (int) $current->product_id,
                'source_sale_document_id',
                'The serial product must appear on the selected sales invoice.',
            );

            if (
                ! empty($customerPartyId)
                && (int) $sale->party_id
                    !== (int) $customerPartyId
            ) {
                throw ValidationException::withMessages([
                    'source_sale_document_id' => [
                        'The sales invoice must belong to the selected customer.',
                    ],
                ]);
            }
        }

        DB::table('inventory_serials')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->update([
                'status' => $data['status'],
                'customer_party_id' => $customerPartyId,
                'source_sale_document_id' => $saleDocumentId,
                'sold_on' => $data['status'] === 'sold'
                    ? (
                        $data['sold_on']
                        ?? $current->sold_on
                        ?? now()->toDateString()
                    )
                    : $current->sold_on,
                'updated_at' => now(),
            ]);

        return DB::table('inventory_serials')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();
    }
}
