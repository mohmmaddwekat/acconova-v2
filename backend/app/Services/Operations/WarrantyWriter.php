<?php

namespace App\Services\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates warranty records and updates their status.
 */
class WarrantyWriter
{
    public function __construct(private readonly CommercialRecordGuards $guards) {}

    public function create(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'party_id' => ['nullable', 'integer'],
            'product_id' => ['required', 'integer'],
            'financial_document_id' => ['nullable', 'integer'],
            'serial_number' => ['nullable', 'string', 'max:160'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->guards->assertTenantRecord(
            'products',
            (int) $data['product_id'],
            $organizationId,
        );

        if (! empty($data['party_id'])) {
            $this->guards->assertPartyRole(
                (int) $data['party_id'],
                'customer',
            );
        }

        if (! empty($data['financial_document_id'])) {
            $document = $this->guards->financialDocument(
                (int) $data['financial_document_id'],
                $organizationId,
                'sale_invoice',
            );

            $this->guards->assertTraceableDocumentStatus(
                $document,
                'financial_document_id',
            );

            if (
                ! empty($data['party_id'])
                && (int) $document->party_id
                    !== (int) $data['party_id']
            ) {
                throw ValidationException::withMessages([
                    'financial_document_id' => [
                        'The warranty invoice must belong to the selected customer.',
                    ],
                ]);
            }

            $this->guards->assertDocumentContainsProduct(
                (int) $document->id,
                (int) $data['product_id'],
                'financial_document_id',
                'The warranty product must appear on the selected sales invoice.',
            );
        }

        $id = DB::table('warranty_records')->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('warranty_records')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->first();
    }

    public function updateStatus(
        Request $request,
        int $organizationId,
        string $table,
        int $record,
        array $allowed,
    ): object {
        $data = $request->validate([
            'status' => [
                'required',
                Rule::in($allowed),
            ],
        ]);

        $this->guards->assertTenantRecord(
            $table,
            $record,
            $organizationId,
        );

        DB::table($table)
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->update([
                'status' => $data['status'],
                'updated_at' => now(),
            ]);

        return DB::table($table)
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();
    }
}
