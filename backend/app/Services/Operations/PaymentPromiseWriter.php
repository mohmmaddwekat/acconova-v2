<?php

namespace App\Services\Operations;

use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates customer payment promises.
 */
class PaymentPromiseWriter
{
    public function __construct(
        private readonly CommercialRecordGuards $guards,
        private readonly ActiveReceiptTotals $receiptTotals,
    ) {}

    public function create(
        Request $request,
        int $organizationId,
    ): object {
        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'financial_document_id' => ['nullable', 'integer'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'promised_on' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->guards->assertPartyRole(
            (int) $data['party_id'],
            'customer',
        );

        $document = null;

        if (! empty($data['financial_document_id'])) {
            $document = DB::table('financial_documents')
                ->where('organization_id', $organizationId)
                ->where('id', (int) $data['financial_document_id'])
                ->where('party_id', (int) $data['party_id'])
                ->where('kind', 'sale_invoice')
                ->whereIn(
                    'status',
                    ['issued', 'partially_paid'],
                )
                ->where('balance_due', '>', 0)
                ->first();

            if (! $document) {
                throw ValidationException::withMessages([
                    'financial_document_id' => [
                        'Choose an open sales invoice belonging to this customer.',
                    ],
                ]);
            }

            if ((float) $data['amount'] > (float) $document->balance_due + 0.00005) {
                throw ValidationException::withMessages([
                    'amount' => [
                        'The promised amount cannot exceed the selected invoice balance.',
                    ],
                ]);
            }
        }

        $workspaceCurrency = strtoupper(
            (string) (
                app(TenantContext::class)
                    ->organization()
                    ->preferences['currency']
                ?? 'ILS'
            ),
        );

        $baselineReceived = $document
            ? $this->receiptTotals->forInvoice(
                $organizationId,
                (int) $document->id,
            )
            : $this->receiptTotals->forParty(
                $organizationId,
                (int) $data['party_id'],
                $workspaceCurrency,
            );

        $id = DB::table('payment_promises')->insertGetId([
            'organization_id' => $organizationId,
            ...$data,
            'baseline_balance' => $document
                ? $document->balance_due
                : null,
            'baseline_received_total' => number_format(
                $baselineReceived,
                4,
                '.',
                '',
            ),
            'status' => 'open',
            'fulfilled_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('payment_promises')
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
                    'open',
                    'fulfilled',
                    'missed',
                    'cancelled',
                ]),
            ],
        ]);

        $current = DB::table('payment_promises')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();

        abort_unless($current, 404);

        $transitions = [
            'open' => [
                'fulfilled',
                'missed',
                'cancelled',
            ],
            'missed' => [
                'open',
                'fulfilled',
                'cancelled',
            ],
            'fulfilled' => [],
            'cancelled' => [],
        ];

        if (
            $data['status'] !== $current->status
            && ! in_array(
                $data['status'],
                $transitions[
                    $current->status
                ] ?? [],
                true,
            )
        ) {
            throw ValidationException::withMessages([
                'status' => [
                    'This payment promise status transition is not allowed.',
                ],
            ]);
        }

        DB::table('payment_promises')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->update([
                'status' => $data['status'],
                'fulfilled_at' => $data['status'] === 'fulfilled'
                        ? ($current->fulfilled_at ?? now())
                        : null,
                'updated_at' => now(),
            ]);

        return DB::table('payment_promises')
            ->where('organization_id', $organizationId)
            ->where('id', $record)
            ->first();
    }
}
