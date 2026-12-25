<?php

namespace App\Services\Operations;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates return requests.
 */
class ReturnRequestWriter
{
    public function create(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'financial_document_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:160'],
            'total_quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $document = DB::table('financial_documents')
            ->where('organization_id', $organizationId)
            ->where('id', (int) $data['financial_document_id'])
            ->whereIn(
                'kind',
                ['sale_invoice', 'purchase_invoice'],
            )
            ->whereIn(
                'status',
                ['issued', 'partially_paid', 'paid', 'overpaid'],
            )
            ->first();

        abort_unless($document, 404);

        $documentQuantity = (float) DB::table(
            'financial_document_lines',
        )
            ->where(
                'financial_document_id',
                $document->id,
            )
            ->sum('quantity');

        $reservedReturnQuantity = (float) DB::table(
            'return_requests',
        )
            ->where(
                'organization_id',
                $organizationId,
            )
            ->where(
                'financial_document_id',
                $document->id,
            )
            ->whereNotIn(
                'status',
                ['rejected', 'cancelled'],
            )
            ->sum('total_quantity');

        $returnableQuantity = max(
            $documentQuantity
            - $reservedReturnQuantity,
            0,
        );

        if (
            (float) $data['total_quantity']
            > $returnableQuantity + 0.00005
        ) {
            throw ValidationException::withMessages([
                'total_quantity' => [
                    'Return quantity exceeds the quantity still available to return on the original invoice.',
                ],
            ]);
        }

        $id = DB::table('return_requests')->insertGetId([
            'organization_id' => $organizationId,
            'financial_document_id' => $document->id,
            'party_id' => $document->party_id,
            'kind' => $document->kind === 'sale_invoice'
                ? 'sale_return'
                : 'purchase_return',
            'status' => 'requested',
            'reason' => $data['reason'],
            'total_quantity' => $data['total_quantity'],
            'items' => null,
            'notes' => $data['notes'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('return_requests')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->first();
    }

    public function update(
        Request $request,
        int $organizationId,
        int $record,
    ): object {
        $current = DB::table('return_requests')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();

        abort_unless($current, 404);

        $data = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'requested',
                    'approved',
                    'received',
                    'completed',
                    'rejected',
                    'cancelled',
                ]),
            ],
        ]);

        $transitions = [
            'requested' => [
                'approved',
                'rejected',
                'cancelled',
            ],
            'approved' => [
                'received',
                'cancelled',
            ],
            'received' => [
                'completed',
            ],
            'completed' => [],
            'rejected' => [],
            'cancelled' => [],
        ];

        $allowed =
            $transitions[$current->status]
            ?? [];

        if (
            $data['status'] !== $current->status
            && ! in_array(
                $data['status'],
                $allowed,
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'This return status transition is not allowed.',
                ],
            ]);
        }

        DB::table('return_requests')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->update([
                'status' => $data['status'],
                'updated_at' => now(),
            ]);

        return DB::table('return_requests')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();
    }
}
