<?php

namespace App\Services\Operations;

use App\Models\Party;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared checks that a record, party, document and product belong together
 * before a commercial record is written.
 */
class CommercialRecordGuards
{
    public function assertTenantRecord(
        string $table,
        int $id,
        int $organizationId,
    ): void {
        abort_unless(
            DB::table($table)
                ->where('organization_id', $organizationId)
                ->where('id', $id)
                ->exists(),
            404,
        );
    }

    public function financialDocument(
        int $documentId,
        int $organizationId,
        string $kind,
    ): object {
        $document = DB::table('financial_documents')
            ->where('organization_id', $organizationId)
            ->where('id', $documentId)
            ->where('kind', $kind)
            ->first();

        if (! $document) {
            throw ValidationException::withMessages([
                'financial_document_id' => [
                    $kind === 'sale_invoice'
                        ? 'Choose a sales invoice from this workspace.'
                        : 'Choose a purchase invoice from this workspace.',
                ],
            ]);
        }

        return $document;
    }

    public function assertTraceableDocumentStatus(
        object $document,
        string $field,
    ): void {
        if (
            ! in_array(
                $document->status,
                [
                    'issued',
                    'partially_paid',
                    'paid',
                    'overpaid',
                ],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                $field => [
                    'Choose an issued, paid or partially paid invoice for traceability.',
                ],
            ]);
        }
    }

    public function assertDocumentContainsProduct(
        int $documentId,
        int $productId,
        string $field,
        string $message,
    ): void {
        $exists = DB::table(
            'financial_document_lines',
        )
            ->where(
                'financial_document_id',
                $documentId,
            )
            ->where('product_id', $productId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                $field => [$message],
            ]);
        }
    }

    public function assertPartyRole(
        int $partyId,
        string $role,
    ): void {
        $exists = Party::query()
            ->usableForNewBusiness()
            ->whereKey($partyId)
            ->whereHas(
                'roles',
                fn ($query) => $query->where('role', $role),
            )
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages([
                'party_id' => [
                    $role === 'customer'
                        ? 'Choose an active customer.'
                        : 'Choose an active supplier.',
                ],
            ]);
        }
    }
}
